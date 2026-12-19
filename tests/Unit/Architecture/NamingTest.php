<?php

namespace Tests\Unit\Architecture;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Tests\Unit\Architecture\Support\ApplicationSource;
use Tests\Unit\Architecture\Support\SourceDeclaration;

class NamingTest extends TestCase
{
    /**
     * Value objects that need not be readonly, with the reason.
     *
     * @var array<class-string, string>
     */
    private const array VALUE_OBJECTS_NOT_READONLY = [
        'App\ValueObjects\CrewBidLineId' => 'Stateless static parser with no instance properties to protect.',
    ];

    public function test_every_application_declaration_matches_its_psr4_path_and_case(): void
    {
        $violations = [];

        foreach ($this->declarationsIn('App') as $declaration) {
            if ($declaration->name !== $declaration->expectedName) {
                $violations[] = "{$declaration->path} declares {$declaration->name}; PSR-4 requires {$declaration->expectedName}.";
            }
        }

        $this->assertSame([], $violations);
    }

    public function test_enums_namespace_declares_only_enums(): void
    {
        $violations = [];

        foreach ($this->declarationsIn('App\Enums') as $declaration) {
            if ($declaration->kind !== 'enum') {
                $violations[] = "{$declaration->name} is a {$declaration->kind}; App\\Enums must declare enums.";
            }
        }

        $this->assertSame([], $violations);
    }

    public function test_models_extend_the_eloquent_model(): void
    {
        $violations = [];

        foreach ($this->declarationsIn('App\Models') as $declaration) {
            if (! is_subclass_of($declaration->name, Model::class)) {
                $violations[] = "{$declaration->name} must extend ".Model::class.'.';
            }
        }

        $this->assertSame([], $violations);
    }

    public function test_controllers_extend_the_application_controller(): void
    {
        $violations = [];

        foreach ($this->declarationsIn('App\Http\Controllers') as $declaration) {
            if ($declaration->name !== Controller::class && ! is_subclass_of($declaration->name, Controller::class)) {
                $violations[] = "{$declaration->name} must extend ".Controller::class.'.';
            }
        }

        $this->assertSame([], $violations);
    }

    /**
     * @param  list<string>  $excludedNamespaces
     */
    #[DataProvider('suffixRules')]
    public function test_classes_in_the_namespace_end_with_its_suffix(string $namespace, string $suffix, array $excludedNamespaces): void
    {
        $violations = [];

        foreach ($this->declarationsIn($namespace, $excludedNamespaces) as $declaration) {
            if (! $declaration->isClass() || ! str_ends_with($declaration->shortName(), $suffix)) {
                $violations[] = "{$declaration->name} must be a class whose name ends in {$suffix}.";
            }
        }

        $this->assertSame([], $violations);
    }

    /**
     * @return iterable<string, array{string, string, list<string>}>
     */
    public static function suffixRules(): iterable
    {
        yield 'form requests' => ['App\Http\Requests', 'Request', []];
        yield 'policies' => ['App\Policies', 'Policy', ['App\Policies\Concerns']];
        yield 'mappers' => ['App\Mappers', 'Mapper', []];
        yield 'flight release presenters' => ['App\View\Presenters\FlightRelease', 'Presenter', []];
    }

    public function test_actions_expose_a_public_handle_method(): void
    {
        $violations = [];

        foreach ($this->declarationsIn('App\Actions') as $declaration) {
            $reflection = new ReflectionClass($declaration->name);

            if (! $reflection->hasMethod('handle') || ! $reflection->getMethod('handle')->isPublic()) {
                $violations[] = "{$declaration->name} must expose a public handle() method.";
            }
        }

        $this->assertSame([], $violations);
    }

    public function test_value_objects_are_final_and_readonly(): void
    {
        $violations = [];

        foreach ($this->declarationsIn('App\ValueObjects') as $declaration) {
            $reflection = new ReflectionClass($declaration->name);

            if (! $reflection->isFinal()) {
                $violations[] = "{$declaration->name} must be final.";
            }

            if (! $reflection->isReadOnly() && ! array_key_exists($declaration->name, self::VALUE_OBJECTS_NOT_READONLY)) {
                $violations[] = "{$declaration->name} must be readonly.";
            }
        }

        $this->assertSame([], $violations);
    }

    public function test_readonly_exceptions_name_existing_mutable_value_objects(): void
    {
        $staleExceptions = [];

        foreach (array_keys(self::VALUE_OBJECTS_NOT_READONLY) as $className) {
            if (! class_exists($className) || (new ReflectionClass($className))->isReadOnly()) {
                $staleExceptions[] = "{$className} no longer needs a readonly exception.";
            }
        }

        $this->assertSame([], $staleExceptions);
    }

    /**
     * Declarations in the namespace, failing when the rule's scope matches nothing.
     *
     * @param  list<string>  $excludedNamespaces
     * @return list<SourceDeclaration>
     */
    private function declarationsIn(string $namespace, array $excludedNamespaces = []): array
    {
        $declarations = array_values(array_filter(
            ApplicationSource::in($namespace),
            function (SourceDeclaration $declaration) use ($excludedNamespaces): bool {
                foreach ($excludedNamespaces as $excludedNamespace) {
                    if ($declaration->isInNamespace($excludedNamespace)) {
                        return false;
                    }
                }

                return true;
            },
        ));

        $this->assertNotEmpty($declarations, "The rule for {$namespace} matches no declarations.");

        return $declarations;
    }
}
