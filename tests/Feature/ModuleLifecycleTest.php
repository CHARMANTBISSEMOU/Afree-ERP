<?php
declare(strict_types=1);
namespace Tests\Feature;
use Afree\Base\Modules\ModuleLifecycle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;
final class ModuleLifecycleTest extends TestCase
{
    use RefreshDatabase;
    private function org(): string
    {
        $id=(string)Str::uuid();
        DB::table('base_organizations')->insert(['id'=>$id,'key'=>(string)Str::uuid()]);
        return $id;
    }
    private function member(string $org,bool $administrator=false): User
    {
        $u=User::factory()->create();
        $m=DB::table('base_memberships')->insertGetId(['user_id'=>$u->id,'organization_id'=>$org]);
        $code=$administrator?'admin':'member';
        $rid=DB::table('base_roles')->where('code',$code)->value('id')??DB::table('base_roles')->insertGetId(['code'=>$code]);
        DB::table('base_membership_roles')->insert(['membership_id'=>$m,'role_id'=>$rid]);
        $permission=DB::table('base_permissions')->where('code','afree.home.read')->value('id')??DB::table('base_permissions')->insertGetId(['code'=>'afree.home.read']);
        DB::table('base_role_permissions')->insertOrIgnore(['role_id'=>$rid,'permission_id'=>$permission]);
        if ($administrator) {
            $p=DB::table('base_permissions')->where('code','afree.modules.manage')->value('id');
            DB::table('base_role_permissions')->insertOrIgnore(['role_id'=>$rid,'permission_id'=>$p]);
        }
        return $u;
    }
    private function install(string $id): void
    {
        $this->post('/modules/'.$id.'/installer')->assertRedirect('/modules/'.$id.'/prete')->assertSessionHasNoErrors();
        $this->get('/modules/'.$id.'/prete')->assertOk()->assertSee('Ouvrir l’extension')->assertSee('Fermer');
    }
    private function grantToAdmin(string ...$codes): void
    {
        $role = DB::table('base_roles')->where('code', 'admin')->value('id');
        foreach ($codes as $code) {
            DB::table('base_permissions')->insertOrIgnore(['code' => $code]);
            $permission = DB::table('base_permissions')->where('code', $code)->value('id');
            DB::table('base_role_permissions')->insertOrIgnore(['role_id' => $role, 'permission_id' => $permission]);
        }
    }
    private function stamp(string $org,string $id): string
    {
        $entries=app(ModuleLifecycle::class)->entries($org);
        $flow=app(\Afree\Base\Modules\ExtensionFlow::class);
        return $flow->fingerprint($org,$flow->removalPlan($id,$entries));
    }
    public function test_installation_is_atomic_and_catalog_lists_only_available_extensions(): void
    {
        $org=$this->org();
        $this->actingAs($this->member($org,true))->withSession(['organization_id'=>$org]);
        $this->get('/accueil')->assertOk()->assertSee('Télécharger les extensions')->assertSee('/espace/afree_org',false);
        $this->get('/modules')->assertOk()->assertSee('/modules/afree_catalog',false)->assertDontSee('/modules/afree_org',false);
        $this->followingRedirects()->get('/espace/afree_org')->assertOk();
        $this->post('/modules/afree_org/installer')->assertForbidden();
        $this->get('/modules/afree_org/desinstaller')->assertForbidden();
        $this->post('/modules/afree_org/desinstaller')->assertForbidden();
        $this->get('/modules/afree_billing')->assertOk()->assertSee('Installez d’abord ces extensions')->assertSee('/modules/afree_partners',false);
        $this->post('/modules/afree_billing/installer')->assertRedirect('/modules/afree_billing')->assertSessionHasErrors('module');
        $this->assertDatabaseMissing('base_module_installations',['organization_id'=>$org,'module_id'=>'afree_billing']);
        $this->install('afree_catalog');
        $this->get('/modules')->assertOk()->assertDontSee('href="'.route('afree.modules.details','afree_catalog').'"',false);
        $this->get('/espace/afree_catalog')->assertOk()->assertSee('<h1>Catalogue</h1>',false);
        if (\Illuminate\Support\Facades\Route::has('catalog.products.index')) {
            // Installer ou administrer les extensions ne donne pas les droits métier.
            $this->get('/accueil')->assertOk()->assertDontSee('/espace/afree_catalog/produits', false);
            $this->get('/espace/afree_catalog/produits')->assertForbidden();
            $this->get('/espace/afree_catalog/nouveau-produit')->assertForbidden();
            $this->grantToAdmin('catalog.product.read');
            $this->get('/accueil')->assertOk()->assertSee('/espace/afree_catalog/produits', false);
            $this->get('/espace/afree_catalog/produits')->assertOk()->assertSee('<h1>Produits</h1>', false);
            $this->get('/espace/afree_catalog/nouveau-produit')->assertForbidden();
            $this->grantToAdmin('catalog.product.create');
            $this->get('/espace/afree_catalog/nouveau-produit')->assertOk()->assertSee('<h1>Nouveau produit</h1>', false);
        } else {
            $this->get('/espace/afree_catalog/nouveau-produit')->assertOk()->assertSee('<h1>Ajouter un produit</h1>', false);
        }
        $this->get('/espace/afree_catalog/services')->assertOk()->assertSee('<h1>Services</h1>',false);
        $this->get('/espace/afree_catalog/toto')->assertNotFound();
        $this->install('afree_catalog');
        $this->assertDatabaseCount('base_module_previews',1);
        $this->post('/modules/afree_catalog/desinstaller',['stamp'=>$this->stamp($org,'afree_catalog'),'confirmed'=>'1'])->assertRedirect('/modules');
        $this->get('/espace/afree_catalog')->assertNotFound();
        $this->get('/modules')->assertSee('/modules/afree_catalog',false);
        $this->install('afree_catalog');
        $this->assertDatabaseCount('base_module_previews',1);
    }
    public function test_catalogue_preview_only_offers_actions_available_to_the_current_role(): void
    {
        $org = $this->org();
        $this->actingAs($this->member($org, true))->withSession(['organization_id' => $org]);
        $this->install('afree_catalog');

        $this->get('/espace/afree_catalog')->assertOk()
            ->assertSee('Demandez les droits Catalogue à l’administrateur de votre entreprise.')
            ->assertDontSee(route('catalog.products.index'), false);
        $this->get('/espace/afree_catalog/produits')->assertForbidden();

        $this->grantToAdmin('catalog.product.read');
        $this->get('/espace/afree_catalog')->assertOk()
            ->assertSee(route('catalog.products.index'), false)
            ->assertDontSee(route('catalog.special-prices.index'), false);
        $this->get('/espace/afree_catalog/produits')->assertOk();
        $this->get('/espace/afree_catalog/tarifs-speciaux')->assertForbidden();

        $this->grantToAdmin('catalog.price.update');
        $this->get('/espace/afree_catalog')->assertOk()
            ->assertSee(route('catalog.special-prices.index'), false);
    }

    public function test_home_prompts_only_authorized_users_before_first_extension(): void
    {
        $org=$this->org();
        $member=$this->member($org);
        $admin=$this->member($org,true);
        $marker='data-testid="extension-welcome"';
        $this->actingAs($member)->withSession(['organization_id'=>$org]);
        $this->get('/accueil')->assertOk()->assertDontSee($marker,false);
        $this->actingAs($admin)->withSession(['organization_id'=>$org]);
        $this->get('/accueil')->assertOk()->assertSee($marker,false);
        $this->install('afree_catalog');
        $this->get('/accueil')->assertOk()->assertDontSee($marker,false);
        $this->post('/modules/afree_catalog/desinstaller',['stamp'=>$this->stamp($org,'afree_catalog'),'confirmed'=>'1'])->assertRedirect('/modules');
        $this->get('/accueil')->assertOk()->assertSee($marker,false);
    }
    public function test_all_installed_extensions_have_a_reachable_removal_screen(): void
    {
        $org=$this->org();
        $admin=$this->member($org,true);
        $member=$this->member($org);
        $this->actingAs($admin)->withSession(['organization_id'=>$org]);
        $this->get('/accueil')->assertOk()->assertSee('Extensions installées');
        $this->get('/modules/installees')->assertOk()->assertSee('Aucune extension installée');
        $lifecycle=app(ModuleLifecycle::class);
        $lifecycle->enablePreviews($org);
        $list=$this->get('/modules/installees')->assertOk();
        $count=0;
        foreach(array_keys($lifecycle->catalog()) as $id) {
            $url=route('afree.modules.removal',$id);
            if($id==='afree_org') {
                $list->assertDontSee($url,false);
                $this->get($url)->assertForbidden();
                continue;
            }
            $list->assertSee($url,false);
            $this->get($url)->assertOk();
            $count++;
        }
        $this->assertSame(9,$count);
        $this->actingAs($member)->withSession(['organization_id'=>$org]);
        $this->get('/modules/installees')->assertForbidden();
    }

    public function test_cascade_is_confirmed_and_removes_only_dependent_extensions(): void
    {
        $org=$this->org();
        $this->actingAs($this->member($org,true))->withSession(['organization_id'=>$org]);
        app(ModuleLifecycle::class)->enablePreviews($org);
        $entries=app(ModuleLifecycle::class)->entries($org);
        $this->assertCount(10,$entries);
        if (\Illuminate\Support\Facades\Route::has('catalog.products.index')) {
            $this->grantToAdmin('catalog.product.read', 'catalog.product.create', 'catalog.price.update', 'catalog.category.manage', 'catalog.unit.manage', 'catalog.taxrate.manage');
        }
        if (\Illuminate\Support\Facades\Route::has('reporting.alerts.index')) {
            $this->get(route('reporting.alerts.index'))->assertForbidden();
            $this->grantToAdmin('reporting.alert.read');
        }
        if (\Illuminate\Support\Facades\Route::has('billing.invoices.index')) {
            $this->get(route('billing.invoices.index'))->assertForbidden();
            $this->grantToAdmin('billing.invoice.read');
        }
        if (\Illuminate\Support\Facades\Route::has('billing.invoices.create')) {
            $this->get(route('billing.invoices.create'))->assertForbidden();
            $this->grantToAdmin('billing.invoice.create');
        }
        if (\Illuminate\Support\Facades\Route::has('reporting.reports.index')) {
            $url = route('reporting.reports.index');
            $this->get($url)->assertForbidden();
            $this->get('/accueil')->assertOk()->assertDontSee('Consulter les rapports');
            $this->grantToAdmin('reporting.report.run');
            $this->get('/accueil')->assertOk()->assertSee('Consulter les rapports');
        }
        if (\Illuminate\Support\Facades\Route::has('billing.payments.index')) {
            $this->get(route('billing.payments.index'))->assertForbidden();
            $this->grantToAdmin('billing.payment.read');
        }
        if (\Illuminate\Support\Facades\Route::has('sales.quotes.index')) {
            $this->get(route('sales.quotes.index'))->assertForbidden();
            $this->grantToAdmin('sales.quote.read');
        }
        if (\Illuminate\Support\Facades\Route::has('sales.deliveries.index')) {
            $this->get(route('sales.deliveries.index'))->assertForbidden();
            $this->grantToAdmin('sales.order.read');
        }
        if (\Illuminate\Support\Facades\Route::has('reporting.dashboard')) {
            $this->get(route('reporting.dashboard'))->assertForbidden();
            $this->grantToAdmin('reporting.dashboard.read');
        }
        $businessTabs = [
            'afree_stock/disponibilites' => ['inventory.stock.index', 'inventory.stock.read'],
            'afree_purchases/commandes-fournisseurs' => ['purchase.orders.index', 'purchase.order.read'],
        ];
        foreach ($entries as $key => $module) {
            $this->assertSame('active', $module['state']);
            foreach (array_keys($module['preview']['tabs']) as $slug) {
                $tab = $key.'/'.$slug;
                $response = $this->get('/espace/'.$tab);
                if ($tab === 'afree_org/apercu-du-profil') {
                    $response->assertRedirectToRoute('organisation.profil.voir');
                    $this->get(route('organisation.profil.voir'))->assertOk();
                } elseif (isset($businessTabs[$tab]) && \Illuminate\Support\Facades\Route::has($businessTabs[$tab][0])) {
                    [$route, $permission] = $businessTabs[$tab];
                    $response->assertRedirectToRoute($route);
                    $this->get(route($route))->assertForbidden();
                    $this->grantToAdmin($permission);
                    $this->get(route($route))->assertOk();
                } else {
                    $response->assertOk();
                }
            }
        }
        $this->followingRedirects()->get('/espace/afree_org')->assertSee('/espace/afree_partners/clients',false);
        if (\Illuminate\Support\Facades\Route::has('billing.invoices.create')) {
            $this->get('/espace/afree_billing/creer-facture')->assertOk()->assertSee('<h1>Nouvelle facture</h1>', false);
        } else {
            $this->get('/espace/afree_billing/creer-facture')->assertOk()->assertSee('<h1>Créer une facture</h1>', false);
        }
        $this->get('/modules/afree_partners/desinstaller')->assertOk()->assertSee('/modules/afree_billing/desinstaller',false)->assertSee('Tout désinstaller');
        $stamp=$this->stamp($org,'afree_partners');
        $this->post('/modules/afree_partners/desinstaller',['stamp'=>$stamp,'confirmed'=>'1'])->assertSessionHasErrors('module');
        $this->post('/modules/afree_partners/desinstaller',['stamp'=>str_repeat('0',64),'confirmed'=>'1','cascade'=>'1'])->assertSessionHasErrors('module');
        $this->post('/modules/afree_partners/desinstaller',['stamp'=>$stamp,'cascade'=>'1'])->assertSessionHasErrors('confirmed');
        $this->get('/espace/afree_billing')->assertOk();
        $this->post('/modules/afree_partners/desinstaller',['stamp'=>$stamp,'confirmed'=>'1','cascade'=>'1'])->assertRedirect('/modules')->assertSessionHasNoErrors();
        $this->get('/espace/afree_partners')->assertNotFound();
        $this->get('/espace/afree_billing')->assertNotFound();
        $this->get('/espace/afree_catalog')->assertOk();
        $this->get('/espace/afree_hr')->assertOk();
        $this->followingRedirects()->get('/espace/afree_org')->assertOk()->assertDontSee('/espace/afree_partners/clients',false);
        $this->assertDatabaseHas('base_module_previews',['organization_id'=>$org,'module_id'=>'afree_billing']);
    }
    public function test_permission_and_tenant_boundary_apply_to_menu_and_direct_routes(): void
    {
        $a=$this->org(); $b=$this->org();
        $admin=$this->member($a,true);
        $other=$this->member($b,true);
        $plain=$this->member($a);
        $this->actingAs($admin)->withSession(['organization_id'=>$a]);
        $this->install('afree_catalog');
        $this->actingAs($plain)->withSession(['organization_id'=>$a]);
        $this->get('/accueil')->assertOk()->assertDontSee('/espace/afree_catalog',false);
        $this->get('/espace/afree_catalog')->assertForbidden();
        $this->post('/modules/afree_catalog/desinstaller')->assertForbidden();
        $this->actingAs($other)->withSession(['organization_id'=>$b]);
        $this->get('/espace/afree_catalog')->assertNotFound();
        $this->get('/accueil')->assertDontSee('/espace/afree_catalog',false);
        $this->followingRedirects()->get('/espace/afree_org')->assertOk();
        $this->assertDatabaseMissing('base_module_installations',['organization_id'=>$b]);
    }
    public function test_dashboard_navigation_and_pdf_follow_access_permissions(): void
    {
        $org=$this->org();
        $this->actingAs($this->member($org,true))->withSession(['organization_id'=>$org]);
        $this->get('/accueil')->assertOk()->assertSee('<h1>Accueil</h1>',false)->assertDontSee('50 000 FCFA');
        app(ModuleLifecycle::class)->enablePreviews($org);
        $personnel = '/espace/afree_hr/personnel';
        if (\Illuminate\Support\Facades\Route::has('hr.employees.index')) {
            $personnel = route('hr.employees.index');
            $this->get($personnel)->assertForbidden();
            $this->grantToAdmin('hr.employee.read');
        }
        $this->get('/accueil')->assertOk()->assertSee('<h1>Accueil</h1>', false)
            ->assertDontSee('30 000 FCFA')->assertDontSee('Facture exemple EX-001')
            ->assertSee($personnel, false);
        if (\Illuminate\Support\Facades\Route::has('billing.invoices.index')) {
            $this->grantToAdmin('billing.invoice.read');
            $this->get('/espace/afree_billing/factures')->assertOk()->assertSee('<h1>Factures</h1>', false);
        } else {
            $this->get('/espace/afree_billing/factures')->assertOk()->assertSee('Générer le PDF d’exemple')->assertSee('EX-001');
        }
        $pdf=$this->get('/espace/afree_billing/factures/exemple-pdf')->assertOk()->assertHeader('Content-Type','application/pdf');
        $this->assertStringStartsWith('%PDF-1.4',$pdf->getContent());
        $this->assertStringContainsString('30 000 FCFA',$pdf->getContent());
        $this->actingAs($this->member($org))->withSession(['organization_id'=>$org]);
        $this->get('/accueil')->assertOk()->assertDontSee('30 000 FCFA');
        $this->get('/espace/afree_billing/factures/exemple-pdf')->assertForbidden();
    }

    public function test_workflows_open_native_screens_in_business_order_only_for_active_org_and_role(): void
    {
        $org = $this->org();
        $other = $this->org();
        $admin = $this->member($org, true);
        $member = $this->member($org);
        $this->actingAs($admin)->withSession(['organization_id' => $org]);
        app(ModuleLifecycle::class)->enablePreviews($org);
        $this->grantToAdmin(
            'org.profil.lire', 'partners.supplier.read', 'catalog.product.read', 'purchase.order.read',
            'purchase.receipt.create', 'inventory.stock.read', 'partners.customer.read',
            'sales.quote.read', 'sales.order.read', 'billing.invoice.read', 'billing.payment.read',
            'hr.employee.read', 'hr.leave.read', 'reporting.dashboard.read', 'reporting.report.run', 'reporting.alert.read'
        );

        $response = $this->get('/accueil')->assertOk();
        $html = $response->getContent();
        preg_match('/<section[^>]+data-workflow="approvisionnement".*?<\/section>/s', $html, $matches);
        $this->assertNotEmpty($matches);
        $offset = -1;
        foreach (['partners.suppliers.index', 'catalog.products.index', 'purchase.orders.index', 'purchase.receipts.index', 'inventory.stock.index', 'inventory.adjustments.index'] as $route) {
            $url = route($route);
            $found = strpos($matches[0], $url);
            $this->assertIsInt($found);
            $this->assertGreaterThan($offset, $found);
            $offset = $found;
            $this->get($url)->assertOk();
        }
        $response->assertSee('data-workflow="vente"', false)
            ->assertSee('data-workflow="encaissement"', false)
            ->assertSee('data-workflow="equipe"', false)
            ->assertSee('data-workflow="pilotage"', false);

        $this->actingAs($member)->withSession(['organization_id' => $org]);
        $this->get('/accueil')->assertOk()->assertDontSee('data-workflow="approvisionnement"', false);
        $this->get(route('inventory.stock.index'))->assertForbidden();

        $this->actingAs($this->member($other, true))->withSession(['organization_id' => $other]);
        $this->get('/accueil')->assertOk()->assertDontSee('data-workflow="vente"', false);
        $this->get(route('sales.quotes.index'))->assertNotFound();
    }

    public function test_home_action_guide_uses_real_forms_and_respects_permissions_and_organization(): void
    {
        $org = $this->org();
        $other = $this->org();
        $this->actingAs($this->member($org, true))->withSession(['organization_id' => $org]);

        $markers = [
            'data-home-action="product"',
            'data-home-action="stock"',
            'data-home-action="quote"',
        ];
        $this->get('/accueil')->assertOk()
            ->assertDontSee($markers[0], false)
            ->assertDontSee($markers[1], false)
            ->assertDontSee($markers[2], false);
        app(ModuleLifecycle::class)->enablePreviews($org);
        // A user who can open these extensions cannot assume creation permissions.
        $this->grantToAdmin('catalog.product.read', 'inventory.stock.read', 'sales.quote.read');
        $this->get('/accueil')->assertOk()
            ->assertDontSee($markers[0], false)
            ->assertDontSee($markers[1], false)
            ->assertDontSee($markers[2], false);

        $this->grantToAdmin('catalog.product.create', 'inventory.movement.create', 'sales.quote.create');
        $this->get('/accueil')->assertOk()
            ->assertSee('Que voulez-vous faire ?')
            ->assertSeeInOrder($markers, false)
            ->assertSee('Pour démarrer votre stock');
        foreach (['catalog.products.create', 'inventory.movements.receipt.create', 'sales.quotes.create'] as $route) {
            $this->get(route($route))->assertOk();
        }

        $this->actingAs($this->member($org))->withSession(['organization_id' => $org]);
        $this->get('/accueil')->assertOk()
            ->assertDontSee($markers[0], false)
            ->assertDontSee($markers[1], false)
            ->assertDontSee($markers[2], false);

        $this->actingAs($this->member($other, true))->withSession(['organization_id' => $other]);
        $this->get('/accueil')->assertOk()
            ->assertDontSee($markers[0], false)
            ->assertDontSee($markers[1], false)
            ->assertDontSee($markers[2], false);
    }

    public function test_stream_reports_real_installation_steps_and_does_not_report_false_success(): void
    {
        $org=$this->org();
        $this->actingAs($this->member($org,true))->withSession(['organization_id'=>$org]);
        $reply=$this->post('/modules/afree_billing/installer',[],['Accept'=>'application/x-ndjson'])->assertOk();
        $events=array_map(fn($line)=>json_decode($line,true,512,JSON_THROW_ON_ERROR),explode("\n",trim($reply->streamedContent())));
        $this->assertSame(['checking','error'],array_column($events,'stage'));
        $this->assertDatabaseMissing('base_module_installations',['organization_id'=>$org,'module_id'=>'afree_billing']);
        $reply=$this->post('/modules/afree_hr/installer',[],['Accept'=>'application/x-ndjson'])->assertOk();
        $events=array_map(fn($line)=>json_decode($line,true,512,JSON_THROW_ON_ERROR),explode("\n",trim($reply->streamedContent())));
        $this->assertSame(['checking','downloading','installing','ready'],array_column($events,'stage'));
        $this->assertDatabaseHas('base_module_installations',['organization_id'=>$org,'module_id'=>'afree_hr','state'=>'active']);
    }
    public function test_top_shortcuts_and_profile_respect_permissions(): void
    {
        $org=$this->org();
        $admin=$this->member($org,true);
        $this->actingAs($admin)->withSession(['organization_id'=>$org]);
        $this->get('/accueil')->assertOk()->assertSee('Raccourcis de l’espace')->assertSee($admin->name)
            ->assertSee('Profil')->assertSee('Se déconnecter')->assertSee('Télécharger les extensions')->assertDontSee('Voir les alertes');
        app(ModuleLifecycle::class)->enablePreviews($org);
        if (\Illuminate\Support\Facades\Route::has('reporting.reports.index')) {
            $this->grantToAdmin('reporting.report.run');
        }
        $this->get('/accueil')->assertOk()->assertSee('Consulter les rapports')->assertSee('Voir les alertes');
        $this->actingAs($this->member($org))->withSession(['organization_id'=>$org]);
        $this->get('/accueil')->assertOk()->assertDontSee('Télécharger les extensions')->assertDontSee('Voir les alertes');
    }


    public function test_one_click_installs_only_confirmed_prerequisites_then_requested_extension(): void
    {
        $org=$this->org();
        $this->actingAs($this->member($org,true))->withSession(['organization_id'=>$org]);
        $this->install('afree_catalog');
        $flow=app(\Afree\Base\Modules\ExtensionFlow::class);
        $lifecycle=app(ModuleLifecycle::class);
        $plan=$flow->installationPlan('afree_billing',$lifecycle->entries($org));
        $ids=array_keys($plan);
        $this->assertSame('afree_billing',end($ids));
        $this->assertContains('afree_partners',$ids);
        $this->assertContains('afree_sales',$ids);
        $this->assertNotContains('afree_catalog',$ids);
        $this->assertNotContains('afree_hr',$ids);
        $stamp=$flow->fingerprint($org,$plan);
        $this->get('/modules/afree_billing')->assertOk()->assertSee('Tout installer')->assertSee($stamp);
        $this->post('/modules/afree_billing/installer',['install_stamp'=>str_repeat('0',64)])
            ->assertSessionHasErrors('module');
        $this->assertDatabaseCount('base_module_installations',1);
        $reply=$this->post('/modules/afree_billing/installer',['install_stamp'=>$stamp],['Accept'=>'application/x-ndjson'])->assertOk();
        $events=array_map(fn($line)=>json_decode($line,true,512,JSON_THROW_ON_ERROR),explode("\n",trim($reply->streamedContent())));
        $this->assertSame('ready',end($events)['stage']);
        $messages=array_column(array_values(array_filter($events,fn($e)=>$e['stage']==='installing')),'message');
        $this->assertSame(array_map(fn($e)=>'Installation et activation : '.$e['name'].'…',array_values($plan)),$messages);
        foreach ($ids as $id) {
            $this->assertDatabaseHas('base_module_installations',['organization_id'=>$org,'module_id'=>$id,'state'=>'active']);
        }
        $this->assertDatabaseCount('base_module_installations',1+count($ids));
        $this->get('/modules/afree_billing/prete')->assertOk()->assertSee('Ouvrir l’extension')->assertSee('Fermer');
    }
}
