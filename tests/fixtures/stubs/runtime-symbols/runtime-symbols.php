<?php

// These symbols exist in every PHP runtime, but with other signatures: the reader has to report what is written here.

function strlen(array $not_the_runtime_name, ?float $second = null): true
{
}

class RuntimeSymbolsParent
{
    /** @tentative-return-type */
    public function inherited(int $value): ?string
    {
    }
}

class ArrayObject extends RuntimeSymbolsParent
{
    public function __construct(string $not_the_runtime_name)
    {
    }

    /** @tentative-return-type */
    public function count(): string
    {
    }

    public function getFlags() // the type is not declared
    {
    }
}

interface RuntimeSymbolsInterface
{
    public function fromInterface(int $value): ?string;
}

abstract class RuntimeSymbolsAbstract implements RuntimeSymbolsInterface
{
}

class RuntimeSymbolsChild extends RuntimeSymbolsAbstract
{
}

class RuntimeSymbolsGrandparent
{
    public function mixedCase(): object
    {
    }
}

class RuntimeSymbolsOverride extends RuntimeSymbolsGrandparent
{
    // method names are case-insensitive, so this overrides "mixedCase()"
    public function MIXEDCase(): stdClass
    {
    }
}

class RuntimeSymbolsOverrideChild extends RuntimeSymbolsOverride
{
}
