<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Architecture\Support\ApplicationSource;
use Tests\Unit\Architecture\Support\SourceDeclaration;

class LayeringTest extends TestCase
{
    /**
     * @param  list<string>  $scopes
     * @param  list<string>  $forbiddenNamespaces
     */
    #[DataProvider('layerBoundaries')]
    public function test_layer_does_not_depend_on_forbidden_namespaces(array $scopes, array $forbiddenNamespaces): void
    {
        $violations = [];

        foreach ($this->declarationsIn($scopes) as $declaration) {
            foreach ($declaration->dependencies as $dependency) {
                $forbiddenNamespace = $this->forbiddenNamespaceOf($dependency, $forbiddenNamespaces);

                if ($forbiddenNamespace !== null) {
                    $violations[] = "{$declaration->name} depends on {$dependency}; this layer must not depend on {$forbiddenNamespace}.";
                }
            }
        }

        $this->assertSame([], $violations);
    }

    /**
     * @return iterable<string, array{list<string>, list<string>}>
     */
    public static function layerBoundaries(): iterable
    {
        yield 'DTOs, value objects and enums' => [
            ['App\DTOs', 'App\ValueObjects', 'App\Enums'],
            ['App\Actions', 'App\Models', 'App\Services', 'App\Http', 'App\Livewire', 'App\Filament', 'App\View'],
        ];

        yield 'services and mappers' => [
            ['App\Services', 'App\Mappers'],
            ['App\Http\Controllers', 'App\Http\Requests', 'App\Livewire', 'App\Filament', 'App\View'],
        ];

        yield 'flight plan parsing' => [
            ['App\Services\FlightPlan\Extractor'],
            ['App\Actions', 'App\Http', 'App\Livewire', 'App\Filament', 'App\View', 'App\Mappers'],
        ];

        yield 'view models and presenters' => [
            ['App\View\Models', 'App\View\Presenters'],
            [
                'App\Models',
                'App\Actions',
                'App\Services\Infrastructure',
                'App\Services\Clients',
                'App\Services\FlightPlan\Extractor',
                'App\Services\Schedule\Extractor',
            ],
        ];
    }

    /**
     * Declarations in every scope, failing when a scope matches nothing.
     *
     * @param  list<string>  $scopes
     * @return list<SourceDeclaration>
     */
    private function declarationsIn(array $scopes): array
    {
        $declarations = [];

        foreach ($scopes as $scope) {
            $scopeDeclarations = ApplicationSource::in($scope);

            $this->assertNotEmpty($scopeDeclarations, "The layer scope {$scope} matches no declarations.");

            array_push($declarations, ...$scopeDeclarations);
        }

        return $declarations;
    }

    /**
     * @param  list<string>  $forbiddenNamespaces
     */
    private function forbiddenNamespaceOf(string $dependency, array $forbiddenNamespaces): ?string
    {
        foreach ($forbiddenNamespaces as $forbiddenNamespace) {
            if (ApplicationSource::belongsToNamespace($dependency, $forbiddenNamespace)) {
                return $forbiddenNamespace;
            }
        }

        return null;
    }
}
