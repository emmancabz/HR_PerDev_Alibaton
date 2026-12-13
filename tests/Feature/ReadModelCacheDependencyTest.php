<?php

namespace Tests\Feature;

use App\Http\Middleware\InvalidateReadModelCache;
use App\Models\User;
use App\Enums\UserRole;
use App\Support\ReadModelCache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class ReadModelCacheDependencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertTrue(app()->environment('testing'));

        config(['cache.default' => 'array']);

        Cache::store('array')->flush();

        // Simulate production cache behavior using only
        // the isolated in-memory testing cache.
        $this->app->instance('env', 'production');
    }

    protected function tearDown(): void
    {
        $this->app->instance('env', 'testing');

        parent::tearDown();
    }

    private function request(
        string $domain,
        string $method = 'POST',
        int $status = 200,
    ): void {
        $middleware = new InvalidateReadModelCache();

        $middleware->handle(
            Request::create('/test', $method),
            fn () => response('', $status),
            $domain,
        );
    }

    public function test_successful_writes_invalidate_expected_dependencies(): void
    {
        $dependencies = [
            'performance' => ['succession'],
            'competency' => ['learning', 'training', 'succession'],
            'learning' => ['competency', 'training', 'succession'],
            'training' => ['competency', 'succession'],
            'users' => [
                'performance', 'competency', 'learning',
                'training', 'succession', 'recognition',
            ],
            'succession' => [],
            'recognition' => [],
        ];

        foreach ($dependencies as $domain => $related) {
            $before = ReadModelCache::revisions();

            $this->request($domain);

            $expected = array_unique(array_merge(
                [$domain],
                ['dashboard', 'reports', 'users', 'notifications'],
                $related,
            ));

            foreach ($before as $name => $revision) {
                $this->assertSame(
                    $revision + (in_array($name, $expected, true) ? 1 : 0),
                    ReadModelCache::generation($name),
                    "{$domain} mutation: unexpected {$name} revision",
                );
            }
        }
    }

    public function test_reads_and_failed_writes_do_not_invalidate_cache(): void
    {
        $before = ReadModelCache::revisions();

        foreach (['GET', 'HEAD', 'OPTIONS'] as $method) {
            $this->request('competency', $method);
        }

        foreach ([403, 409, 422, 500] as $status) {
            $this->request('competency', 'POST', $status);
        }

        $this->assertSame(
            $before,
            ReadModelCache::revisions(),
        );
    }

    public function test_dependent_module_cache_rebuilds_after_write(): void
    {
        $actor = new User();

        $actor->forceFill([
            'id' => 90001,
            'role' => UserRole::Admin,
        ]);

        $value = 'old';

        $build = function () use (&$value) {
            return $value;
        };

        $this->assertSame(
            'old',
            ReadModelCache::remember('learning', $actor, $build),
        );

        $value = 'new';

        $this->assertSame(
            'old',
            ReadModelCache::remember('learning', $actor, $build),
        );

        $this->request('competency');

        $this->assertSame(
            'new',
            ReadModelCache::remember('learning', $actor, $build),
        );
    }

    public function test_non_production_cache_behavior_remains_unchanged(): void
    {
        $this->app->instance('env', 'testing');

        $before = ReadModelCache::revisions();

        $this->request('learning');

        $this->assertSame(
            $before,
            ReadModelCache::revisions(),
        );
    }
}
