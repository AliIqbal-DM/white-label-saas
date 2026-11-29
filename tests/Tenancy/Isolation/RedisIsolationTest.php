<?php

namespace Tests\Tenancy\Isolation;

use App\Actions\Branding\SaveBranding;
use App\Support\Branding\BrandingCache;
use App\Support\Branding\TenantBrandingResolver;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis as RedisFacade;
use PHPUnit\Framework\Attributes\Group;
use Redis;

/**
 * Proves Stancl's cache tags on one Redis database.
 *
 * The other tenancy tests use the array store. That store supports tags,
 * so a facade write inside a tenant does not throw. It still cannot prove
 * this. CacheTenancyBootstrapper replaces the cache manager on each
 * bootstrap, and an array store only keeps the values held by that object.
 * Tagged writes disappear when tenancy ends, and they never share storage
 * with the repository BrandingCache captured at boot. Redis is one store
 * for both, so Acme's tagged key and the untagged branding entry can be
 * read side by side.
 */
#[Group('redis')]
class RedisIsolationTest extends IsolationTestCase
{
    private const PREFIX = 'wl_test_isolation_';

    private const DATABASE = 15;

    private ?Redis $redis = null;

    protected function setUp(): void
    {
        if (getenv('REDIS_TESTS') !== '1') {
            $this->markTestSkipped('Set REDIS_TESTS=1 to run Redis isolation tests.');
        }

        if (! extension_loaded('redis')) {
            $this->fail('REDIS_TESTS=1 but the phpredis extension is not loaded.');
        }

        parent::setUp();

        // Before the first tenant bootstrap, so the cache manager tenancy
        // restores is this Redis store and not the array store.
        $this->useDedicatedRedis();
        $this->tenants();
    }

    protected function tearDown(): void
    {
        if ($this->redis instanceof Redis) {
            $this->deleteOwnKeys();
            $this->redis->close();
            $this->redis = null;
        }

        parent::tearDown();
    }

    public function test_a_cache_facade_value_in_acme_is_not_readable_in_globex(): void
    {
        $this->acme->run(function () {
            Cache::put('marker', 'from-acme', 60);
            $this->assertSame('from-acme', Cache::get('marker'));
        });

        $this->globex->run(function () {
            $this->assertNull(Cache::get('marker'));
            Cache::put('marker', 'from-globex', 60);
            $this->assertSame('from-globex', Cache::get('marker'));
        });

        $this->acme->run(function () {
            $this->assertSame('from-acme', Cache::get('marker'));
        });

        $keys = $this->ownKeys();
        $this->assertTrue($this->contains($keys, 'tag:tenantacme:entries'));
        $this->assertTrue($this->contains($keys, 'tag:tenantglobex:entries'));
    }

    public function test_a_facade_write_does_not_replace_the_untagged_branding_entry(): void
    {
        $this->leaveTenant();

        app(SaveBranding::class)($this->acme, [
            'app_name' => 'Acme Desk',
            'primary_color' => '#112233',
            'accent_color' => '#ABCDEF',
            'support_email' => 'help@acme.test',
        ]);
        app(SaveBranding::class)($this->globex, [
            'app_name' => 'Globex Desk',
            'primary_color' => '#F59E0B',
            'accent_color' => '#4F46E5',
            'support_email' => 'help@globex.test',
        ]);

        $this->acme->run(fn () => app(TenantBrandingResolver::class)->current());
        $this->globex->run(fn () => app(TenantBrandingResolver::class)->current());

        $this->assertSame('Acme Desk', app(BrandingCache::class)->get($this->acme)['app_name']);
        $this->assertSame('Globex Desk', app(BrandingCache::class)->get($this->globex)['app_name']);

        $this->acme->run(function () {
            Cache::put('branding:v1:acme', ['app_name' => 'Tagged leak'], 60);
            $this->assertSame('Tagged leak', Cache::get('branding:v1:acme')['app_name']);
        });

        $this->assertSame('Acme Desk', app(BrandingCache::class)->get($this->acme)['app_name']);

        $this->globex->run(function () {
            $this->assertNull(Cache::get('branding:v1:acme'));
            $this->assertSame('Globex Desk', app(BrandingCache::class)->get($this->globex)['app_name']);
        });

        $this->acme->run(function () {
            Cache::forget('branding:v1:acme');
            $this->assertNull(Cache::get('branding:v1:acme'));
        });

        $this->assertSame('Acme Desk', app(BrandingCache::class)->get($this->acme)['app_name']);
        $this->assertSame('Globex Desk', app(BrandingCache::class)->get($this->globex)['app_name']);

        $this->leaveTenant();

        app(BrandingCache::class)->forget($this->acme);

        $this->assertNull(app(BrandingCache::class)->get($this->acme));
        $this->assertSame('Globex Desk', app(BrandingCache::class)->get($this->globex)['app_name']);

        $keys = $this->ownKeys();
        $this->assertTrue($this->contains($keys, 'branding:v1:globex'));
        $this->assertFalse($this->contains($keys, 'branding:v1:acme'));
    }

    /**
     * Database 15 and a private prefix. Only keys with that prefix are deleted.
     */
    private function useDedicatedRedis(): void
    {
        config([
            'cache.default' => 'redis',
            'cache.prefix' => 'isolation',
            'database.redis.options.prefix' => self::PREFIX,
            'database.redis.cache.database' => (string) self::DATABASE,
            'database.redis.default.database' => (string) self::DATABASE,
        ]);

        // The manager copies database.redis when it is first built. Drop it
        // so the dedicated database and prefix are the ones that connect.
        $this->app->forgetInstance('redis');
        $this->app->forgetInstance('redis.connection');
        RedisFacade::clearResolvedInstances();

        $this->app->forgetInstance('cache');
        $this->app->forgetInstance('cache.store');
        Cache::clearResolvedInstances();
        $this->app->forgetInstance(BrandingCache::class);

        $this->app->make('cache');
        $this->deleteOwnKeys();
    }

    private function deleteOwnKeys(): void
    {
        $keys = $this->ownKeys();

        if ($keys === []) {
            return;
        }

        $this->redis()->del($keys);
    }

    /**
     * @return list<string>
     */
    private function ownKeys(): array
    {
        $redis = $this->redis();
        $cursor = null;
        $found = [];

        do {
            $keys = $redis->scan($cursor, self::PREFIX.'*', 200);

            if ($keys === false) {
                break;
            }

            foreach ($keys as $key) {
                $found[] = $key;
            }
        } while ($cursor !== 0 && $cursor !== null && $cursor !== '0');

        return $found;
    }

    private function redis(): Redis
    {
        if ($this->redis instanceof Redis) {
            return $this->redis;
        }

        $config = config('database.redis.cache');
        $redis = new Redis;
        $redis->connect((string) ($config['host'] ?? '127.0.0.1'), (int) ($config['port'] ?? 6379));

        $password = $config['password'] ?? null;

        if (is_string($password) && $password !== '' && $password !== 'null') {
            $redis->auth($password);
        }

        $redis->select(self::DATABASE);
        $redis->setOption(Redis::OPT_PREFIX, '');

        return $this->redis = $redis;
    }

    /**
     * @param  list<string>  $keys
     */
    private function contains(array $keys, string $fragment): bool
    {
        foreach ($keys as $key) {
            if (str_contains($key, $fragment)) {
                return true;
            }
        }

        return false;
    }
}
