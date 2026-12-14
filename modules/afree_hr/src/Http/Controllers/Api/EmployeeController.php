<?php

declare(strict_types=1);
namespace Afree\Hr\Http\Controllers\Api;
use Afree\Hr\Contracts\Events\EmployeeCreated;
use Afree\Hr\Contracts\Events\EmployeeTerminated;
use Afree\Hr\Http\Requests\StoreEmployeeRequest;
use Afree\Hr\Http\Requests\UpdateEmployeeRequest;
use Afree\Hr\Infrastructure\Models\Employee;
use Afree\Hr\Security\HrGate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Routing\Controller;
final class EmployeeController extends Controller {
 private function org(Request $r,HrGate $gate,string $permission): string { $o=$r->attributes->get('organization_id'); abort_unless(is_string($o)&&$gate->allows((int)$r->user()->id,$o,$permission),403); return $o; }
 public function index(Request $r,HrGate $gate) { $o=$this->org($r,$gate,'hr.employee.read'); $q=Employee::with('position')->where('organization_id',$o); if($s=trim((string)$r->query('q',''))){$q->where(fn($w)=>$w->where('first_name','like','%'.$s.'%')->orWhere('last_name','like','%'.$s.'%')->orWhere('employee_number','like','%'.$s.'%')->orWhere('email','like','%'.$s.'%'));} if($status=$r->query('status')) $q->where('status',$status); if($position=$r->query('job_position_id')) $q->where('job_position_id',$position); return $q->orderBy('last_name')->orderBy('first_name')->paginate(min(max((int)$r->query('per_page',20),1),100))->withQueryString(); }
 public function store(StoreEmployeeRequest $r,HrGate $gate) { $o=$this->org($r,$gate,'hr.employee.create'); $d=$r->validated(); if(!empty($d['user_id'])) abort_if(Employee::where('organization_id',$o)->where('user_id',$d['user_id'])->exists(),422,'Ce compte est déjà lié à un dossier employé.'); $d['organization_id']=$o; $d['created_by']=(int)$r->user()->id; $e=DB::transaction(fn()=>Employee::create($d)); event(new EmployeeCreated($e->id,$o,(int)$r->user()->id)); return response()->json($e->load('position'),201); }
 public function show(Request $r,HrGate $gate,string $employee) { $o=$r->attributes->get('organization_id'); abort_unless(is_string($o),403); $id=(int)$r->user()->id; if($gate->allows($id,$o,'hr.employee.read')) { $with=$gate->allows($id,$o,'hr.contract.read')?['position','contracts']:['position']; return Employee::with($with)->where('organization_id',$o)->findOrFail($employee); } abort_unless($gate->allows($id,$o,'hr.employee.read_self'),403); $own=app(\Afree\Hr\Contracts\Services\EmployeeAccountResolver::class)->findEmployeeIdByUserId($id,$o); abort_unless($own===$employee,403); return Employee::with('position')->where('organization_id',$o)->findOrFail($employee); }
 public function update(UpdateEmployeeRequest $r,HrGate $gate,string $employee) { $o=$this->org($r,$gate,'hr.employee.update'); $e=Employee::where('organization_id',$o)->findOrFail($employee); $d=$r->validated(); if(array_key_exists('user_id',$d)&&$d['user_id']!==null) abort_if(Employee::where('organization_id',$o)->where('user_id',$d['user_id'])->where('id','!=',$e->id)->exists(),422,'Ce compte est déjà lié à un dossier employé.'); $d['updated_by']=(int)$r->user()->id; $e->update($d); return $e->fresh(['position']); }
 public function terminate(Request $r,HrGate $gate,string $employee) { $o=$this->org($r,$gate,'hr.employee.terminate'); $e=Employee::where('organization_id',$o)->where('status',Employee::STATUS_ACTIVE)->findOrFail($employee); $d=$r->validate(['termination_date'=>'required|date|after_or_equal:hire_date']); DB::transaction(function()use($e,$d,$r,$o){$e->update(['status'=>Employee::STATUS_TERMINATED,'termination_date'=>$d['termination_date'],'updated_by'=>(int)$r->user()->id]); $e->contracts()->where('status','active')->whereDate('start_date','<=',$d['termination_date'])->update(['status'=>'ended','end_date'=>$d['termination_date']]);}); event(new EmployeeTerminated($e->id,$o,(int)$r->user()->id,$d['termination_date'])); return $e->fresh(); }
 public function rehire(Request $r,HrGate $gate,string $employee) { $o=$this->org($r,$gate,'hr.employee.rehire'); $e=Employee::where('organization_id',$o)->where('status',Employee::STATUS_TERMINATED)->findOrFail($employee); $d=$r->validate(['hire_date'=>'required|date|after_or_equal:termination_date']); $e->update(['status'=>Employee::STATUS_ACTIVE,'hire_date'=>$d['hire_date'],'termination_date'=>null,'updated_by'=>(int)$r->user()->id]); return $e->fresh(); }
}
