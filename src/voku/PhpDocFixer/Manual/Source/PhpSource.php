<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\Manual\Source;

use voku\PhpDocFixer\PhpStubs\PhpStubsReader;

/**
 * One version of php-src, so a directory with the stubs and with the C files that register the ini settings.
 */
final class PhpSource
{
    private const STUB_EXTENSION = '.stub.php';

    /**
     * @var array<string, Signature|false>|null
     */
    private ?array $signatures = null;

    /**
     * @var array<string, Declaration>|null
     */
    private ?array $declarations = null;

    /**
     * @var array<string, IniSetting|false>|null
     */
    private ?array $iniSettings = null;

    private ?CFunctions $functions = null;

    /**
     * @var array<int, string>
     */
    private array $errors = [];

    public function __construct(
        public readonly string $path,
        public readonly string $label,
        public readonly bool $isReleased = true
    ) {
    }

    public static function fromDirectory(string $path, ?string $label = null): self
    {
        $header = @\file_get_contents($path . '/main/php_version.h');
        \preg_match('/define PHP_VERSION "(\d+\.\d+)(\.0(?:-dev|alpha|beta|RC))?/i', (string) $header, $match);

        return new self($path, $match[1] ?? $label ?? \basename($path), isset($match[1]) && !isset($match[2]));
    }

    /**
     * @return Signature|false|null Null if the stubs do not have it, false if they declare it more than once.
     */
    public function findSignature(string $name): Signature|false|null
    {
        $this->readStubs();

        return $this->signatures[\strtolower(\ltrim($name, '\\'))] ?? null;
    }

    /**
     * @return array<string, Declaration> Everything that needs a page in the manual, keyed by the lower-case name.
     */
    public function declarations(): array
    {
        $this->readStubs();

        return $this->declarations ?? [];
    }

    /**
     * @return IniSetting|false|null Null if the C files do not have it, false if they register it with different flags.
     */
    public function findIniSetting(string $name): IniSetting|false|null
    {
        $this->iniSettings ??= (new IniSettingReader($this->path))->read();

        return $this->iniSettings[$name] ?? null;
    }

    /**
     * @return string|null The C code of a PHP function, null if it was not found.
     */
    public function findCode(string $name): ?string
    {
        $this->functions ??= new CFunctions($this->path);

        $signature = $this->findSignature($name);

        return $this->functions->findCode($signature instanceof Signature ? $signature->implementation : $name);
    }

    /**
     * @return array<int, string> The stubs that could not be read completely, e.g. because the syntax is too new. Empty
     *                            if no rule needed them.
     */
    public function errors(): array
    {
        return $this->errors;
    }

    private function readStubs(): void
    {
        if ($this->signatures !== null) {
            return;
        }

        $phpCode = (new PhpStubsReader($this->path, true, self::STUB_EXTENSION))->parseCode();
        foreach ($phpCode->getParseErrors() as $error) {
            $this->errors[] = 'PHP ' . $this->label . ': ' . \str_replace(\realpath($this->path) . '/', '', $error);
        }
        $this->signatures = (new SignatureReader())->read($phpCode);
        $this->declarations = (new DeclarationReader($this->path))->read($phpCode);
    }
}
