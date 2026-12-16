<?php

declare(strict_types=1);
namespace Afree\Hr\Http\Controllers;
use Afree\Hr\Infrastructure\Models\Employee;
use Afree\Hr\Infrastructure\Models\JobPosition;
use Afree\Hr\Security\HrGate;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
final class EmployeePageController extends Controller {
 private function org(Request $r,HrGate $g,string $p):string{$o=$r->attributes->get('organization_id');abort_unless(is_string($o)&&$g->allows((int)$r->user()->id,$o,$p),403);return $o;}
 public function mine(Request $request, HrGate $gate, \Afree\Hr\Contracts\Services\EmployeeAccountResolver $accounts): \Illuminate\Http\RedirectResponse
 {
     $org = $this->org($request, $gate, 'hr.employee.read_self');
     $employee = $accounts->findEmployeeIdByUserId((int)$request->user()->id, $org);
     if ($employee === null) {
         return redirect()->route('afree.profile.settings')->with('module_status', 'Aucun dossier RH actif n’est lié à votre compte dans cette organisation.');
     }

     return redirect()->route('hr.employees.show', $employee);
 }
 public function index(Request $r,HrGate $g):View{$o=$this->org($r,$g,'hr.employee.read');$q=Employee::with('position')->where('organization_id',$o);$term=trim((string)$r->query('q',''));if($term!=='')$q->where(fn($w)=>$w->where('first_name','like','%'.$term.'%')->orWhere('last_name','like','%'.$term.'%')->orWhere('employee_number','like','%'.$term.'%')->orWhere('email','like','%'.$term.'%'));if($r->filled('status'))$q->where('status',$r->query('status'));if($r->filled('job_position_id'))$q->where('job_position_id',$r->query('job_position_id'));return view('hr::employees.index',['employees'=>$q->orderBy('last_name')->paginate(20)->withQueryString(),'positions'=>JobPosition::where('organization_id',$o)->where('active',true)->orderBy('title')->get(),'canCreate'=>$g->allows((int)$r->user()->id,$o,'hr.employee.create')]);}
 public function show(Request $r,HrGate $g,string $employee):View{$o=$r->attributes->get('organization_id');abort_unless(is_string($o),403);$uid=(int)$r->user()->id;if(!$g->allows($uid,$o,'hr.employee.read')){abort_unless($g->allows($uid,$o,'hr.employee.read_self'),403);$own=app(\Afree\Hr\Contracts\Services\EmployeeAccountResolver::class)->findEmployeeIdByUserId($uid,$o);abort_unless($own===$employee,403);}$e=Employee::with(['position','contracts'])->where('organization_id',$o)->findOrFail($employee);$logs=$g->allows($uid,$o,'hr.employee.read')?DB::table('hr_sensitive_access_logs')->where('organization_id',$o)->where('employee_id',$e->id)->latest('created_at')->limit(20)->get():collect();return view('hr::employees.show',['employee'=>$e,'canOpenMyLeave'=>((int)$e->user_id===$uid && $e->isActive() && ($g->allows($uid,$o,'hr.leave.read') || $g->allows($uid,$o,'hr.leave.approve'))),'canReadEmployees'=>$g->allows($uid,$o,'hr.employee.read'),'logs'=>$logs,'canUpdate'=>$g->allows((int)$r->user()->id,$o,'hr.employee.update'),'canReadContracts'=>$g->allows((int)$r->user()->id,$o,'hr.contract.read'),'canReadDocuments'=>$g->allows((int)$r->user()->id,$o,'hr.contract.read_document')]);}
}
