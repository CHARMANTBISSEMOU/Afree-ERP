<?php

declare(strict_types=1);
namespace Afree\Hr\Http\Controllers\Api;
use Afree\Hr\Http\Requests\StoreContractRequest;
use Afree\Hr\Infrastructure\Models\Contract;
use Afree\Hr\Infrastructure\Models\Employee;
use Afree\Hr\Security\HrGate;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
final class ContractController extends Controller {
 private function org(Request $r,HrGate $g,string $p): string {$o=$r->attributes->get('organization_id');abort_unless(is_string($o)&&$g->allows((int)$r->user()->id,$o,$p),403);return $o;}
 public function index(Request $r,HrGate $g){$o=$this->org($r,$g,'hr.contract.read');return Contract::with('employee')->where('organization_id',$o)->latest('start_date')->paginate(30);}
 public function store(StoreContractRequest $r,HrGate $g){$o=$this->org($r,$g,'hr.contract.create');$d=$r->validated();$d['organization_id']=$o;$d['created_by']=(int)$r->user()->id;return response()->json(Contract::create($d)->load('employee'),201);}
 public function show(Request $r,HrGate $g,string $contract){$o=$this->org($r,$g,'hr.contract.read');return Contract::with('employee')->where('organization_id',$o)->findOrFail($contract);}
 public function update(Request $r,HrGate $g,string $contract){$o=$this->org($r,$g,'hr.contract.update');$c=Contract::where('organization_id',$o)->findOrFail($contract);$d=$r->validate(['contract_type'=>'sometimes|required|in:permanent,fixed_term,temporary,internship,consulting','start_date'=>'sometimes|required|date','end_date'=>'sometimes|nullable|date|after_or_equal:start_date','salary'=>'sometimes|nullable|numeric|min:0','currency'=>'sometimes|required|string|size:3','status'=>'sometimes|required|in:draft,active,ended,cancelled','notes'=>'sometimes|nullable|string|max:10000']);$c->update($d);return $c->fresh('employee');}
 public function destroy(Request $r,HrGate $g,string $contract){$o=$this->org($r,$g,'hr.contract.delete');$c=Contract::where('organization_id',$o)->findOrFail($contract);$c->update(['status'=>Contract::STATUS_CANCELLED]);return response()->noContent();}
}
