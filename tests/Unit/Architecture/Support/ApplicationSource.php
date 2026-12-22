<?php

namespace Tests\Unit\Architecture\Support;

use PhpParser\Node;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Enum_;
use PhpParser\Node\Stmt\GroupUse;
use PhpParser\Node\Stmt\Interface_;
use PhpParser\Node\Stmt\Trait_;
use PhpParser\Node\Stmt\Use_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

/**
 * Reads application declarations and their class dependencies from source without loading or booting the application.
 *
 * Dependencies come from resolved names in the syntax tree, so fully qualified references, type declarations,
 * inheritance, interfaces, trait use, attributes, instantiation, static access and `::class` constants all count.
 * Class imports count for every declaration in the file, which also covers types named only in docblocks.
 * Strings and container lookups do not.
 */
final class ApplicationSource
{
    private const string ROOT_NAMESPACE = 'App';

    /** @var list<SourceDeclaration>|null */
    private static ?array $applicationDeclarations = null;

    /**
     * @return list<SourceDeclaration>
     */
    public static function all(): array
    {
        return self::$applicationDeclarations ??= self::readDirectory(dirname(__DIR__, 4).'/app');
    }

    /**
     * Declarations in the namespace or any namespace below it.
     *
     * @return list<SourceDeclaration>
     */
    public static function in(string $namespace): array
    {
        return array_values(array_filter(
            self::all(),
            fn (SourceDeclaration $declaration): bool => $declaration->isInNamespace($namespace),
        ));
    }

    public static function belongsToNamespace(string $name, string $namespace): bool
    {
        return $name === $namespace || str_starts_with($name, $namespace.'\\');
    }

    /**
     * @return list<SourceDeclaration>
     */
    public static function readDirectory(string $directory): array
    {
        $declarations = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS));

        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $relativePath = str_replace('\\', '/', substr($file->getPathname(), strlen($directory) + 1));
            $code = file_get_contents($file->getPathname());

            if ($code === false) {
                throw new RuntimeException("Unable to read {$file->getPathname()}.");
            }

            array_push($declarations, ...self::readSource($code, $relativePath));
        }

        usort($declarations, fn (SourceDeclaration $first, SourceDeclaration $second): int => strcmp($first->name, $second->name));

        return $declarations;
    }

    /**
     * @param  string  $relativePath  Path below the application directory, used to derive the PSR-4 name.
     * @return list<SourceDeclaration>
     */
    public static function readSource(string $code, string $relativePath): array
    {
        $statements = (new ParserFactory)->createForHostVersion()->parse($code);

        if ($statements === null) {
            throw new RuntimeException("Unable to parse {$relativePath}.");
        }

        $traverser = new NodeTraverser(new NameResolver);
        $statements = $traverser->traverse($statements);
        $finder = new NodeFinder;
        $importedClasses = self::importedClasses($statements, $finder);
        $declarations = [];

        /** @var list<ClassLike> $classLikes */
        $classLikes = $finder->find($statements, fn (Node $node): bool => $node instanceof ClassLike && $node->namespacedName !== null);

        foreach ($classLikes as $classLike) {
            $name = $classLike->namespacedName->toString();

            $declarations[] = new SourceDeclaration(
                name: $name,
                kind: self::kindOf($classLike),
                path: $relativePath,
                expectedName: self::expectedName($relativePath),
                dependencies: self::dependenciesOf($classLike, $name, $importedClasses, $finder),
            );
        }

        return $declarations;
    }

    /**
     * @return 'class'|'interface'|'trait'|'enum'
     */
    private static function kindOf(ClassLike $classLike): string
    {
        return match (true) {
            $classLike instanceof Class_ => 'class',
            $classLike instanceof Interface_ => 'interface',
            $classLike instanceof Trait_ => 'trait',
            $classLike instanceof Enum_ => 'enum',
            default => throw new RuntimeException('Unsupported declaration '.$classLike::class.'.'),
        };
    }

    private static function expectedName(string $relativePath): ?string
    {
        if (! str_ends_with($relativePath, '.php')) {
            return null;
        }

        return self::ROOT_NAMESPACE.'\\'.str_replace('/', '\\', substr($relativePath, 0, -4));
    }

    /**
     * @param  array<Node>  $statements
     * @return list<string>
     */
    private static function importedClasses(array $statements, NodeFinder $finder): array
    {
        $importedClasses = [];

        foreach ($finder->findInstanceOf($statements, Use_::class) as $use) {
            foreach ($use->uses as $item) {
                if ($use->type === Use_::TYPE_NORMAL) {
                    $importedClasses[] = $item->name->toString();
                }
            }
        }

        foreach ($finder->findInstanceOf($statements, GroupUse::class) as $groupUse) {
            foreach ($groupUse->uses as $item) {
                if ($groupUse->type === Use_::TYPE_NORMAL || $item->type === Use_::TYPE_NORMAL) {
                    $importedClasses[] = $groupUse->prefix->toString().'\\'.$item->name->toString();
                }
            }
        }

        return $importedClasses;
    }

    /**
     * @param  list<string>  $importedClasses
     * @return list<string>
     */
    private static function dependenciesOf(ClassLike $classLike, string $declarationName, array $importedClasses, NodeFinder $finder): array
    {
        $functionAndConstantNames = [];

        foreach ($finder->findInstanceOf($classLike, FuncCall::class) as $functionCall) {
            if ($functionCall->name instanceof Name) {
                $functionAndConstantNames[spl_object_id($functionCall->name)] = true;
            }
        }

        foreach ($finder->findInstanceOf($classLike, ConstFetch::class) as $constantFetch) {
            $functionAndConstantNames[spl_object_id($constantFetch->name)] = true;
        }

        $dependencies = array_fill_keys($importedClasses, true);

        foreach ($finder->findInstanceOf($classLike, Name\FullyQualified::class) as $name) {
            if (isset($functionAndConstantNames[spl_object_id($name)])) {
                continue;
            }

            $dependencies[$name->toString()] = true;
        }

        unset($dependencies[$declarationName]);

        $dependencies = array_keys($dependencies);
        sort($dependencies);

        return $dependencies;
    }
}
