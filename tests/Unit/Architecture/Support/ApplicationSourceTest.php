<?php

namespace Tests\Unit\Architecture\Support;

use PHPUnit\Framework\TestCase;

class ApplicationSourceTest extends TestCase
{
    public function test_it_reads_dependencies_from_every_kind_of_class_reference(): void
    {
        $source = <<<'PHP'
            <?php

            namespace App\Services\Sample;

            use App\Contracts\Imported;
            use App\DocblockOnly\{Described, Listed};
            use Illuminate\Support\Facades\Cache;

            use function App\Support\helper_function;

            #[\App\Attributes\Marked]
            final class SampleService extends \App\Base\BaseService implements \App\Contracts\Sampled
            {
                use \App\Concerns\SharedBehaviour;

                private ?\App\Models\Typed $property = null;

                /** @var list<Described|Listed> */
                private array $documented = [];

                public function handle(Imported $imported, \App\DTOs\Union|\App\DTOs\Other $value): \App\DTOs\Result
                {
                    $model = new \App\Models\Created;
                    \App\Support\Helper::call(self::class, static::class);
                    $name = \App\Enums\Referenced::class;

                    try {
                        \config('app.name');
                        \PHP_EOL;
                        helper_function();
                        Cache::get('key');
                    } catch (\App\Exceptions\Caught $exception) {
                        return $value instanceof \App\DTOs\Checked ? new \App\DTOs\Result : new \App\DTOs\Result;
                    }

                    return new class extends \App\Base\Anonymous {};
                }
            }
            PHP;

        $declarations = ApplicationSource::readSource($source, 'Services/Sample/SampleService.php');

        $this->assertCount(1, $declarations);
        $this->assertSame([
            'App\Attributes\Marked',
            'App\Base\Anonymous',
            'App\Base\BaseService',
            'App\Concerns\SharedBehaviour',
            'App\Contracts\Imported',
            'App\Contracts\Sampled',
            'App\DTOs\Checked',
            'App\DTOs\Other',
            'App\DTOs\Result',
            'App\DTOs\Union',
            'App\DocblockOnly\Described',
            'App\DocblockOnly\Listed',
            'App\Enums\Referenced',
            'App\Exceptions\Caught',
            'App\Models\Created',
            'App\Models\Typed',
            'App\Support\Helper',
            'Illuminate\Support\Facades\Cache',
        ], $declarations[0]->dependencies);
    }

    public function test_it_reports_the_declared_kind_and_psr4_name_for_each_declaration(): void
    {
        $source = <<<'PHP'
            <?php

            namespace App\Enums;

            enum Status: string {}

            interface Labelled {}

            trait HasStatus {}

            class status {}
            PHP;

        $declarations = ApplicationSource::readSource($source, 'Enums/Status.php');

        $this->assertSame(
            [
                ['App\Enums\Status', 'enum', 'App\Enums\Status'],
                ['App\Enums\Labelled', 'interface', 'App\Enums\Status'],
                ['App\Enums\HasStatus', 'trait', 'App\Enums\Status'],
                ['App\Enums\status', 'class', 'App\Enums\Status'],
            ],
            array_map(
                fn (SourceDeclaration $declaration): array => [$declaration->name, $declaration->kind, $declaration->expectedName],
                $declarations,
            ),
        );
    }

    public function test_namespace_scope_includes_descendants_but_not_namespaces_sharing_a_prefix(): void
    {
        $this->assertTrue(ApplicationSource::belongsToNamespace('App\View\Models', 'App\View\Models'));
        $this->assertTrue(ApplicationSource::belongsToNamespace('App\View\Models\Extract\FlightCardViewModel', 'App\View\Models'));
        $this->assertFalse(ApplicationSource::belongsToNamespace('App\View\ModelsLegacy\Card', 'App\View\Models'));
    }

    public function test_it_discovers_application_declarations_in_nested_directories(): void
    {
        $names = array_map(
            fn (SourceDeclaration $declaration): string => $declaration->name,
            ApplicationSource::in('App\Services\FlightPlan\Extractor'),
        );

        $this->assertContains('App\Services\FlightPlan\Extractor\Etops\EtopsRouteExtractor', $names);
        $this->assertNotContains('App\Services\FlightPlan\FlightTypeClassifier', $names);
    }
}
