<?php

namespace Tests\Unit\Architecture\Support;

/**
 * A class-like declaration found by parsing a PHP source file.
 */
final readonly class SourceDeclaration
{
    /**
     * @param  'class'|'interface'|'trait'|'enum'  $kind
     * @param  list<string>  $dependencies  Fully qualified class-like names the declaration references.
     */
    public function __construct(
        public string $name,
        public string $kind,
        public string $path,
        public ?string $expectedName,
        public array $dependencies,
    ) {}

    public function isClass(): bool
    {
        return $this->kind === 'class';
    }

    public function shortName(): string
    {
        $separator = strrpos($this->name, '\\');

        return $separator === false ? $this->name : substr($this->name, $separator + 1);
    }

    public function isInNamespace(string $namespace): bool
    {
        return ApplicationSource::belongsToNamespace($this->name, $namespace);
    }
}
