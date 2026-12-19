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
     * @param  array<class-string, array<class-string, string>>  $allowedDependencies
     */
    #[DataProvider('layerBoundaries')]
    public function test_layer_does_not_depend_on_forbidden_namespaces(array $scopes, array $forbiddenNamespaces, array $allowedDependencies): void
    {
        $violations = [];

        foreach ($this->declarationsIn($scopes) as $declaration) {
            foreach ($declaration->dependencies as $dependency) {
                $forbiddenNamespace = $this->forbiddenNamespaceOf($dependency, $forbiddenNamespaces);

                if ($forbiddenNamespace !== null && ! isset($allowedDependencies[$declaration->name][$dependency])) {
                    $violations[] = "{$declaration->name} depends on {$dependency}; this layer must not depend on {$forbiddenNamespace}.";
                }
            }
        }

        $this->assertSame([], $violations);
    }

    /**
     * @param  list<string>  $scopes
     * @param  list<string>  $forbiddenNamespaces
     * @param  array<class-string, array<class-string, string>>  $allowedDependencies
     */
    #[DataProvider('layerBoundaries')]
    public function test_layer_exceptions_name_dependencies_that_still_exist(array $scopes, array $forbiddenNamespaces, array $allowedDependencies): void
    {
        $dependenciesByName = [];

        foreach ($this->declarationsIn($scopes) as $declaration) {
            $dependenciesByName[$declaration->name] = $declaration->dependencies;
        }

        $staleExceptions = [];

        foreach ($allowedDependencies as $className => $dependencies) {
            foreach (array_keys($dependencies) as $dependency) {
                if (! in_array($dependency, $dependenciesByName[$className] ?? [], true) || $this->forbiddenNamespaceOf($dependency, $forbiddenNamespaces) === null) {
                    $staleExceptions[] = "{$className} no longer needs an exception for {$dependency}.";
                }
            }
        }

        $this->assertSame([], $staleExceptions);
    }

    /**
     * @return iterable<string, array{list<string>, list<string>, array<class-string, array<class-string, string>>}>
     */
    public static function layerBoundaries(): iterable
    {
        yield 'DTOs, value objects and enums' => [
            ['App\DTOs', 'App\ValueObjects', 'App\Enums'],
            ['App\Actions', 'App\Models', 'App\Services', 'App\Http', 'App\Livewire', 'App\Filament', 'App\View'],
            [
                'App\DTOs\CrewBidsPageData' => [
                    'App\Models\BidPackage' => 'Crew bids page data carries the selected, draft and latest packages to the page.',
                    'App\View\Models\CrewBidSubmissionStatusViewModel' => 'Crew bids page data carries the submission status view model to the page.',
                ],
            ],
        ];

        yield 'services and mappers' => [
            ['App\Services', 'App\Mappers'],
            ['App\Http\Controllers', 'App\Http\Requests', 'App\Livewire', 'App\Filament', 'App\View'],
            [
                'App\Services\CrewBids\AwardedBidSchedule' => [
                    'App\View\Models\Extract\FlightCardViewModel' => 'Awarded schedules reuse the extract flight card for their flight list.',
                ],
            ],
        ];

        yield 'flight plan parsing' => [
            ['App\Services\FlightPlan\Extractor'],
            ['App\Actions', 'App\Http', 'App\Livewire', 'App\Filament', 'App\View', 'App\Mappers'],
            [],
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
            [
                'App\View\Models\CrewBidContextOptions' => [
                    'App\Models\BidAwardReport' => 'Groups loaded award reports into context options without querying.',
                    'App\Models\BidPackage' => 'Groups loaded bid packages into context options without querying.',
                ],
                'App\View\Models\CrewBidsPageDataFactory' => [
                    'App\Models\BidPackage' => 'Existing crew bids page factory queries packages while assembling page data.',
                    'App\Models\CrewBidPayProfile' => 'Existing crew bids page factory loads the pay profile while assembling page data.',
                    'App\Models\User' => 'Existing crew bids page factory assembles page data for the signed-in user.',
                ],
                'App\View\Models\SubmittedBidComparisonViewModel' => [
                    'App\Models\BidPackage' => 'Existing submitted bid comparison queries packages for the same period and fleet.',
                    'App\Models\SubmittedBidSnapshot' => 'Existing submitted bid comparison loads the latest submitted snapshot.',
                    'App\Models\User' => 'Existing submitted bid comparison is built for the signed-in user.',
                ],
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
