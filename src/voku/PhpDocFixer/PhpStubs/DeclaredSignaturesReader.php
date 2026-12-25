<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\PhpStubs;

use PhpParser\Node;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use Symfony\Component\Finder\Finder;
use voku\SimplePhpParser\Parsers\Helper\Utils;

/**
 * Reads only what is written in the stub files, without runtime reflection.
 *
 * "voku/simple-php-code-parser" prefers the reflection of a symbol over the parsed code as soon as the symbol exists in
 * the running PHP process, so the result depends on the local PHP version, the loaded extensions and even on polyfills.
 *
 * @internal
 *
 * @phpstan-type Signature array{return: string|null, params: array<string, string|null>}
 */
final class DeclaredSignaturesReader
{
    private string $path;

    private string $fileExtension;

    public function __construct(string $path, string $fileExtension = '.php')
    {
        $this->path = $path;
        $this->fileExtension = $fileExtension;
    }

    /**
     * @return array
     *
     * @phpstan-return array{signatures: array<string, Signature>, parents: array<string, string>}
     */
    public function parse(): array
    {
        $parser = (new ParserFactory())->createForNewestSupportedVersion();
        $nodeFinder = new NodeFinder();

        $signatures = [];
        $parents = [];
        foreach ($this->findFiles() as $file) {
            try {
                $nodes = $parser->parse((string) \file_get_contents($file)) ?? [];
            } catch (\PhpParser\Error $e) {
                continue;
            }

            $fileSignatures = [];
            $fileParents = [];

            $traverser = new NodeTraverser();
            $traverser->addVisitor(new NameResolver());
            $nodes = $traverser->traverse($nodes);

            $declarations = $nodeFinder->find(
                $nodes,
                static fn (Node $node): bool => $node instanceof Function_ || $node instanceof Class_
            );
            foreach ($declarations as $declaration) {
                if (!isset($declaration->namespacedName)) {
                    continue; // anonymous class
                }

                $name = $declaration->namespacedName->toString();

                if ($declaration instanceof Function_) {
                    $fileSignatures[$name] = $this->readSignature($declaration);

                    continue;
                }

                \assert($declaration instanceof Class_);

                if ($declaration->extends !== null) {
                    $fileParents[$name] = $declaration->extends->toString();
                }

                foreach ($declaration->getMethods() as $method) {
                    $fileSignatures[$name . '::' . $method->name->toString()] = $this->readSignature($method);
                }
            }

            // a symbol can be declared in more than one file (e.g. once per SAPI), the first file wins
            $signatures += $fileSignatures;
            $parents += $fileParents;
        }

        return ['signatures' => $signatures, 'parents' => $parents];
    }

    /**
     * @return array<int, string>
     */
    private function findFiles(): array
    {
        if (\is_file($this->path)) {
            return [$this->path];
        }

        $files = [];
        foreach ((new Finder())->files()->in($this->path)->name('*' . $this->fileExtension)->sortByName() as $file) {
            $files[] = $file->getPathname();
        }

        return $files;
    }

    /**
     * @return array
     *
     * @phpstan-return Signature
     */
    private function readSignature(FunctionLike $function): array
    {
        $params = [];
        foreach ($function->getParams() as $param) {
            if (!$param->var instanceof Variable || !\is_string($param->var->name)) {
                continue;
            }

            $params[$param->var->name] = Utils::typeNodeToString($param->type);
        }

        return [
            'return' => Utils::typeNodeToString($function->getReturnType()),
            'params' => $params,
        ];
    }
}
