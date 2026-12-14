<?php

declare(strict_types=1);

namespace Afree\Reporting\Tests\Feature\Alert;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Inventory\Tests\Support\InventoryTestHelpers;
use Afree\Reporting\Application\Alert\CloseAlert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class StockAlertCycleAuditTest extends TestCase
{
    use RefreshDatabase;
    use InventoryTestHelpers;

    public function test_stock_movements_display_then_reopen_after_manual_close_without_duplicates(): void
    {
        if (! app('router')->has('inventory.api.movements.store')) {
            $this->markTestSkipped('Le parcours complet exige la route de création des mouvements de Stocks (#82).');
        }

        $org = $this->createOrganization();
        $this->loginWithPermissions($org, ['inventory.stock.read','inventory.movement.create','inventory.warehouse.manage',
            ModuleLifecycle::permission('afree_reports'), 'reporting.alert.read']);
        foreach (['download','install','activate'] as $action) {
            app(ModuleLifecycle::class)->apply($org,'afree_reports',$action);
        }
        $p=$this->createCatalogProduct($this->createCatalogUnit(),['name'=>'Cahier cycle réel']);
        $w=$this->postJson('/api/v1/inventory/warehouses',['code'=>'CYCLE','name'=>'Dépôt cycle'])->assertCreated()->json('data.id');
        $move=fn(string $key,string $type,string $qty)=>$this->postJson('/api/v1/inventory/movements',[
            'type'=>$type,'quantity'=>$qty,'product_id'=>$p,'warehouse_id'=>$w,'reason'=>'Recette indépendante',
        ],['Idempotency-Key'=>$key])->assertCreated();
        $alerts=fn()=>DB::table('reporting_alerts')->where('organization_id',$org);
        $active=fn()=>$alerts()->whereNotNull('active_key');
        $balance=fn()=>(int)DB::table('inventory_stock_levels')->where('organization_id',$org)->where('product_id',$p)->where('warehouse_id',$w)->value('physical_qty');
        $view=route('afree.module.page',['afree_reports','alertes']);
        $move('depart','receipt','3');
        $this->putJson('/api/v1/inventory/stock/threshold',['product_id'=>$p,'warehouse_id'=>$w,'alert_threshold'=>'2'])
            ->assertOk()->assertJsonPath('available_quantity','3.000');
        self::assertSame(3,$balance());
        $move('egal','issue','1');
        self::assertSame(2,$balance());
        self::assertSame(0,$active()->count());
        $this->get($view)->assertOk()->assertDontSee('Cahier cycle réel');
        $firstMovement=$move('premiere-baisse','issue','1')->json('data.id');
        self::assertSame(1,$balance());
        self::assertSame(1,$active()->count());
        $first=$active()->first();
        $this->get($view)->assertOk()->assertSee('Cahier cycle réel');
        $move('premiere-baisse','issue','1')->assertJsonPath('data.id',$firstMovement);
        self::assertSame(1,$balance());
        self::assertSame(1,$active()->count());
        self::assertTrue(app(CloseAlert::class)->handle($org,'low_stock',$first->source_id));
        $this->get($view)->assertOk()->assertDontSee('Cahier cycle réel');
        $move('reappro','receipt','2');
        self::assertSame(3,$balance());
        self::assertSame(0,$active()->count());
        $secondMovement=$move('seconde-baisse','issue','2')->json('data.id');
        self::assertSame(1,$balance());
        self::assertSame(1,$active()->count());
        self::assertSame(2,$alerts()->count());
        self::assertNotSame($first->id,$active()->value('id'));
        self::assertSame('closed',$alerts()->where('id',$first->id)->value('status'));
        $move('seconde-baisse','issue','2')->assertJsonPath('data.id',$secondMovement);
        self::assertSame(1,$active()->count());
        self::assertSame(1,$balance());
        $this->get($view)->assertOk()->assertSee('Cahier cycle réel');
    }
}
