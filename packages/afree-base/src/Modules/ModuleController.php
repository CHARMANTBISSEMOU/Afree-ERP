<?php
declare(strict_types=1);
namespace Afree\Base\Modules;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
final class ModuleController
{
    public function __construct(private ModuleLifecycle $modules,private ExtensionFlow $flow) {}
    private function org(Request $r): string { return $r->attributes->get('organization_id'); }
    private function user(Request $r): int { return (int)$r->user()->id; }
    public function home(Request $r): View
    {
        $org=$this->org($r);
        $user=$this->user($r);
        $visible=$this->modules->visible($user,$org);
        $nav=app(WorkspaceNavigation::class);
        $showExtensionWelcome=$this->modules->permitted($user,$org,'afree.modules.manage')
            && !$this->modules->hasDownloadedExtensions($org);
        return view('afree::home',['hasDashboard'=>isset($visible['afree_reports']),'visible'=>$visible,'shortcuts'=>$nav->shortcuts($visible),'showExtensionWelcome'=>$showExtensionWelcome]);
    }
    public function invoicePdf(Request $r): Response
    {
        $module='afree_billing';
        $entry=$this->modules->entries($this->org($r))[$module]??abort(404);
        abort_unless($entry['state']==='active',404);
        abort_unless($this->modules->permitted($this->user($r),$this->org($r),ModuleLifecycle::permission($module)),403);
        return response(PreviewInvoice::pdf(),200,[
            'Content-Type'=>'application/pdf','Content-Disposition'=>'attachment; filename="facture-exemple-EX-001.pdf"',
            'Cache-Control'=>'no-store','X-Content-Type-Options'=>'nosniff',
        ]);
    }
    public function index(Request $r): View
    {
        $entries=$this->flow->ordered($this->modules->entries($this->org($r)));
        $available=array_filter($entries,static fn($m)=>!in_array($m['state'],['active','installed'],true));
        return view('afree::modules.center',['modules'=>$available,'flow'=>$this->flow]);
    }
    public function installed(Request $r): View
    {
        $extensions = [];
        foreach ($this->flow->ordered($this->modules->entries($this->org($r))) as $id => $item) {
            if ($id !== 'afree_org' && in_array($item['state'], ['active', 'installed'], true)) {
                $extensions[] = ['id' => $id, 'name' => $item['name']];
            }
        }
        return view('afree::modules.installed', ['extensions' => $extensions]);
    }

    public function details(Request $r,string $module): View|RedirectResponse
    {
        $entries=$this->modules->entries($this->org($r));
        $item=$entries[$module]??abort(404);
        if ($item['state']==='active') { return redirect()->route('afree.module.page',$module); }
        $plan=$this->flow->installationPlan($module,$entries);
        $missing=$plan;
        unset($missing[$module]);
        return view('afree::modules.install',['module'=>$item,'details'=>$this->flow->presentation($module),'missing'=>$missing,
            'plan'=>$plan,'installStamp'=>$this->flow->fingerprint($this->org($r),$plan)]);
    }
    public function install(Request $r,string $module): RedirectResponse|StreamedResponse
    {
        abort_if($module==='afree_org',403);
        abort_unless(isset($this->modules->catalog()[$module]),404);
        $stamp=$r->input('install_stamp');
        abort_if($stamp!==null && (!is_string($stamp) || !preg_match('/^[a-f0-9]{64}$/D',$stamp)),400);
        if (str_contains($r->header('Accept',''),'application/x-ndjson')) {
            $org=$this->org($r);
            $url=route('afree.module.page',$module);
            $testing=app()->runningUnitTests();
            return response()->stream(function () use ($org,$module,$url,$testing,$stamp):void {
                $emit=static function (string $stage,array $details=[]) use ($testing):void {
                    echo json_encode(['stage'=>$stage]+$details,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n";
                    if (!$testing) {
                        if (ob_get_level()>0) { ob_flush(); }
                        flush();
                    }
                };
                try {
                    $this->flow->install($org,$module,$emit,$stamp);
                    $emit('ready',['url'=>$url]);
                } catch (DomainException $e) {
                    $emit('error',['message'=>$e->getMessage()]);
                } catch (Throwable $e) {
                    report($e);
                    $emit('error',['message'=>'Installation interrompue. Aucun changement partiel n’a été appliqué.']);
                }
            },200,['Content-Type'=>'application/x-ndjson; charset=UTF-8','Cache-Control'=>'no-store, no-transform','X-Accel-Buffering'=>'no']);
        }
        try { $this->flow->install($this->org($r),$module,null,$stamp); }
        catch (DomainException $e) {
            return redirect()->route('afree.modules.details',$module)->withErrors(['module'=>$e->getMessage()]);
        } catch (Throwable $e) {
            report($e);
            return redirect()->route('afree.modules.details',$module)->withErrors(['module'=>'Installation interrompue. Aucun changement partiel n’a été appliqué.']);
        }
        return redirect()->route('afree.modules.ready',$module);
    }
    public function ready(Request $r,string $module): View
    {
        abort_if($module==='afree_org',404);
        $entry=$this->modules->entries($this->org($r))[$module]??abort(404);
        abort_unless($entry['state']==='active',404);
        return view('afree::modules.ready',['module'=>$entry]);
    }
    public function removal(Request $r,string $module): View
    {
        abort_if($module==='afree_org',403);
        $entries=$this->modules->entries($this->org($r));
        $item=$entries[$module]??abort(404);
        abort_unless(in_array($item['state'],['active','installed'],true),404);
        $plan=$this->flow->removalPlan($module,$entries);
        $dependents=$plan;
        unset($dependents[$module]);
        return view('afree::modules.remove',['module'=>$item,'dependents'=>$dependents,'stamp'=>$this->flow->fingerprint($this->org($r),$plan)]);
    }
    public function remove(Request $r,string $module): RedirectResponse
    {
        abort_if($module==='afree_org',403);
        abort_unless(isset($this->modules->catalog()[$module]),404);
        $p=$r->validate(['stamp'=>['required','string','size:64'],'cascade'=>['nullable','in:1'],'confirmed'=>['required','accepted']]);
        try { $this->flow->uninstall($this->org($r),$module,$p['stamp'],($p['cascade']??'0')==='1'); }
        catch (DomainException $e) {
            return redirect()->route('afree.modules.removal',$module)->withErrors(['module'=>$e->getMessage()]);
        }
        return redirect()->route('afree.modules.index')->with('module_status','Désinstallation terminée. Vos données sont conservées.');
    }
    public function page(Request $r,string $module,?string $tab=null): View|RedirectResponse
    {
        if ($module === 'afree_org' && in_array($tab, [null, 'apercu-du-profil'], true)
            && \Illuminate\Support\Facades\Route::has('organisation.profil.voir')) {
            return redirect()->route('organisation.profil.voir');
        }
        $org=$this->org($r); $uid=$this->user($r);
        $entry=$this->modules->entries($org)[$module]??abort(404);
        abort_unless($entry['state']==='active',404);
        abort_unless($this->modules->permitted($uid,$org,ModuleLifecycle::permission($module)),403);
        if ($module === 'afree_hr') {
            return match ($tab) {
                null => redirect()->route('hr.admin.index'),
                'personnel' => redirect()->route('hr.employees.index'),
                'equipes' => redirect()->to(route('hr.admin.index').'#structure'),
                'conges', 'nouveau-conge' => redirect()->route('hr.leaves.index'),
                'presences' => redirect()->to(route('hr.admin.index').'#attendance'),
                default => abort(404),
            };
        }
        if ($module === 'afree_crm' && $tab === 'nouveau-prospect'
            && \Illuminate\Support\Facades\Route::has('crm.leads.create')) {
            return redirect()->route('crm.leads.create');
        }
        $businessRoute = match ([$module, $tab]) {
            ['afree_stock', 'disponibilites'] => 'inventory.stock.index',
            ['afree_stock', 'nouvelle-entree'] => 'inventory.movements.receipt.create',
            ['afree_purchases', 'commandes-fournisseurs'] => 'purchase.orders.index',
            ['afree_purchases', 'nouvelle-commande'] => 'purchase.orders.create',
            default => null,
        };
        if ($businessRoute !== null && \Illuminate\Support\Facades\Route::has($businessRoute)) {
            return redirect()->route($businessRoute);
        }
        if ($module==='afree_reports' && $tab==='tableau-de-bord') {
            return $this->home($r);
        }
        if ($module==='afree_stock' && $tab==='disponibilites') { $entry['preview']['tabs']['disponibilites']='Stock disponible'; }
        $details=$this->flow->presentation($module);
        $own=$details['tasks'] + $entry['preview']['tabs'];
        $tools=[];
        $catalogBlocked = false;
        $catalogLive = $module === 'afree_catalog'
            && \Illuminate\Support\Facades\Route::has('catalog.products.index');
        if ($catalogLive) {
            $catalogLinks = [
                'produits' => ['catalog.products.index', ['catalog.product.read']],
                'services' => ['catalog.services.index', ['catalog.product.read']],
                'nouveau-produit' => ['catalog.products.create', ['catalog.product.read', 'catalog.product.create']],
                'tarifs-speciaux' => ['catalog.special-prices.index', ['catalog.product.read', 'catalog.price.update']],
            ];
            $own['tarifs-speciaux'] = 'Tarifs spéciaux';

            foreach ($catalogLinks as $slug => [$route, $permissions]) {
                foreach ($permissions as $permission) {
                    if (! $this->modules->permitted($uid, $org, $permission)) {
                        $catalogBlocked = true;
                        continue 2;
                    }
                }
                $tools[$slug] = ['label' => $own[$slug], 'url' => route($route)];
            }
        } else {
            foreach ($own as $slug=>$label) { $tools[$slug]=['label'=>$label,'url'=>route('afree.module.page',[$module,$slug])]; }
        }
        foreach ($this->modules->visible($uid,$org) as $source=>$other) {
            foreach ($other['preview']['extensions'][$module]??[] as $slug=>$target) {
                if (!isset($tools[$slug]) && isset($other['preview']['tabs'][$target])) {
                    $tools[$slug]=['label'=>$other['preview']['tabs'][$target],'url'=>route('afree.module.page',[$source,$target])];
                }
            }
        }
        abort_if($tab!==null&&!isset($own[$tab]),404);
        return view('afree::modules.preview',['module'=>$entry,'tools'=>$tools,'activeTab'=>$tab,'pageTitle'=>$tab===null?$entry['name']:$own[$tab],
            'catalogLive'=>$catalogLive,'catalogBlocked'=>$catalogBlocked,'isTask'=>isset($details['tasks'][$tab]),'details'=>$details,'example'=>$this->modules->example($org,$module)??$entry['preview']['example']]);
    }
}
