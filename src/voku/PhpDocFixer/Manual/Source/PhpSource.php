<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\Manual\Source;

/**
 * One version of php-src, so a directory with the stubs and with the C files that register the ini settings.
 */
final class PhpSource
{
    /**
     * @var array<string, Signature>|null
     */
    private ?array $signatures = null;

    /**
     * @var array<string, IniSetting>|null
     */
    private ?array $iniSettings = null;

    private ?CFunctions $functions = null;

    public function __construct(
        public readonly string $path,
        public readonly string $label
    ) {
    }

    public static function fromDirectory(string $path, ?string $label = null): self
    {
        $header = @\file_get_contents($path . '/main/php_version.h');
        $version = $header !== false && \preg_match('/define PHP_VERSION "(\d+\.\d+)/', $header, $match) === 1 ? $match[1] : null;

        return new self($path, $version ?? $label ?? \basename($path));
    }

    /**
     * @return Signature|null Null if the stubs do not have it, or if they declare it more than once.
     */
    public function findSignature(string $name): ?Signature
    {
        $this->signatures ??= (new SignatureReader($this->path))->read();

        return $this->signatures[\strtolower(\ltrim($name, '\\'))] ?? null;
    }

    public function findIniSetting(string $name): ?IniSetting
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

        return $this->functions->findCode($this->findSignature($name)?->implementation ?? $name);
    }
}
