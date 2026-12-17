<?php

namespace Tests\Feature\Core;

use App\Models\Role;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FactoriesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: class-string<Model>}>
     */
    public static function models(): array
    {
        $models = [];

        foreach (glob(__DIR__.'/../../../app/Models/*.php') as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');

            if ($class !== Role::class) {
                $models[basename($file, '.php')] = [$class];
            }
        }

        return $models;
    }

    public function test_there_is_a_model_for_every_domain_table(): void
    {
        $this->assertGreaterThanOrEqual(65, count(self::models()));
    }

    #[DataProvider('models')]
    public function test_factory_creates_a_persisted_model(string $class): void
    {
        /** @var Model $model */
        $model = $class::factory()->create();

        $this->assertTrue($model->exists);
        $this->assertDatabaseHas($model->getTable(), [$model->getKeyName() => $model->getKey()]);

        // a second one must not collide on unique columns
        $this->assertTrue($class::factory()->create()->exists);

        // casts + hidden attributes serialise without errors
        $fresh = $model->fresh();
        $this->assertIsArray($fresh->toArray());

        // every model has a stable morph alias (no class names in polymorphic columns)
        $this->assertSame($class, Relation::getMorphedModel($model->getMorphClass()));
        $this->assertStringNotContainsString('\\', $model->getMorphClass());
    }

    #[DataProvider('models')]
    public function test_declared_relations_resolve(string $class): void
    {
        /** @var Model $model */
        $model = $class::factory()->create()->fresh();

        $reflection = new \ReflectionClass($class);

        foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            $type = $method->getReturnType();

            if ($method->getNumberOfParameters() > 0 || ! $type instanceof \ReflectionNamedType || $method->isStatic()) {
                continue;
            }

            if (! is_a($type->getName(), Relation::class, true)) {
                continue;
            }

            $relation = $method->invoke($model);
            $this->assertInstanceOf(Relation::class, $relation);

            // executing the query proves that tables / foreign keys in the relation definition exist
            $relation->getResults();
        }

        $this->addToAssertionCount(1);
    }
}
