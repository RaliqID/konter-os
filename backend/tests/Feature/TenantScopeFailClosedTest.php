<?php

namespace Tests\Feature;

use App\Modules\Identity\Http\Middleware\TenantScope;
use App\Modules\Identity\Models\Concerns\BelongsToTenant;
use Database\Seeders\TenantSeeder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * G3-1 · Tenant scope fail-closed.
 *
 * Yang dibuktikan: model ber-`tenant_id` TIDAK PERNAH menjalankan query tanpa
 * filter tenant. Konteks yang hilang = exception, bukan "query semua baris".
 */
final class TenantScopeFailClosedTest extends TestCase
{
    protected function tearDown(): void
    {
        if (request()->attributes->has('tenant_id')) {
            request()->attributes->remove('tenant_id');
        }

        parent::tearDown();
    }

    /**
     * Model uji minimal. Tabel `branches` dipakai agar tidak perlu tabel baru.
     *
     * @param  list<string>  $guarded
     */
    private function makeModel(array $guarded = ['id']): Model
    {
        return new class($guarded) extends Model
        {
            use BelongsToTenant;

            protected $table = 'branches';

            /**
             * @param  list<string>  $guarded
             */
            public function __construct(array $guarded = ['id'])
            {
                parent::__construct();
                $this->guarded = $guarded;
            }
        };
    }

    public function test_scope_attached_at_boot(): void
    {
        $scopes = $this->makeModel()->getGlobalScopes();

        $this->assertArrayHasKey(TenantScope::class, $scopes);
    }

    public function test_query_without_tenant_context_throws_instead_of_leaking(): void
    {
        $this->expectExceptionMessageMatches('/Tenant context tidak tersedia/i');

        $this->makeModel()->newQuery()->count();
    }

    public function test_query_is_filtered_by_request_tenant_context(): void
    {
        $tenantA = (string) TenantSeeder::DEFAULT_TENANT_ID;
        $tenantB = (string) Str::uuid7();

        $migrator = DB::connection('pgsql_migrator');
        $migrator->table('tenants')->insert(['id' => $tenantB, 'name' => 'Tenant B', 'timezone' => 'Asia/Jakarta']);
        $migrator->table('branches')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $tenantB,
            'code' => 'BR-FC',
            'name' => 'Cabang B',
            'timezone' => 'Asia/Jakarta',
            'is_active' => true,
        ]);

        request()->attributes->set('tenant_id', $tenantA);

        $tenantIds = $this->makeModel()->newQuery()->get()->pluck('tenant_id')->unique()->values()->all();

        $this->assertNotContains($tenantB, $tenantIds, 'Tenant lain tidak boleh ikut terambil.');
        $this->assertSame([$tenantA], $tenantIds);

        request()->attributes->remove('tenant_id');

        $migrator->statement('DELETE FROM branches WHERE tenant_id = ?', [$tenantB]);
        $migrator->statement('DELETE FROM tenants WHERE id = ?', [$tenantB]);
    }

    public function test_creating_stamps_tenant_id_from_context(): void
    {
        $tenantA = (string) TenantSeeder::DEFAULT_TENANT_ID;
        request()->attributes->set('tenant_id', $tenantA);

        $code = 'BR-STAMP-'.substr(str_replace('-', '', (string) Str::uuid7()), 0, 12);

        $model = $this->makeModel(['id', 'tenant_id']);
        $model->fill([
            'code' => $code,
            'name' => 'Cabang Stempel',
            'timezone' => 'Asia/Jakarta',
            'is_active' => true,
        ]);
        $model->setAttribute('id', (string) Str::uuid7());
        $model->save();

        $this->assertSame($tenantA, $model->getAttribute('tenant_id'));

        request()->attributes->remove('tenant_id');

        DB::connection('pgsql_migrator')->statement('DELETE FROM branches WHERE code = ?', [$code]);
    }

    public function test_creating_without_context_throws(): void
    {
        $model = $this->makeModel(['id', 'tenant_id']);
        $model->setAttribute('id', (string) Str::uuid7());
        $model->setAttribute('code', 'BR-NOCTX-'.substr(str_replace('-', '', (string) Str::uuid7()), 0, 8));
        $model->setAttribute('name', 'Tanpa Konteks');

        $this->expectExceptionMessageMatches('/tanpa tenant context/i');

        $model->save();
    }

    public function test_tenant_id_is_not_mass_assignable(): void
    {
        $model = $this->makeModel(['id', 'tenant_id']);
        $model->fill(['tenant_id' => '01900000-0000-7000-8000-ffffffffffff']);

        $this->assertNull($model->getAttribute('tenant_id'));
    }

    public function test_builder_type_is_untouched(): void
    {
        request()->attributes->set('tenant_id', (string) TenantSeeder::DEFAULT_TENANT_ID);

        $this->assertInstanceOf(Builder::class, $this->makeModel()->newQuery());

        request()->attributes->remove('tenant_id');
    }
}
