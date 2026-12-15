<?php

declare(strict_types=1);
namespace Afree\Hr\Http\Controllers\Api;
use Afree\Hr\Infrastructure\Models\JobPosition;
use Afree\Hr\Security\HrGate;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
final class JobPositionController extends Controller {
 private function org(Request $r,HrGate $g,string $p): string {$o=$r->attributes->get('organization_id');abort_unless(is_string($o)&&$g->allows((int)$r->user()->id,$o,$p),403);return $o;}
 public function index(Request $r,HrGate $g){$o=$this->org($r,$g,'hr.position.read');return JobPosition::where('organization_id',$o)->orderBy('title')->paginate(50);}
 public function show(Request $r,HrGate $g,string $position){$o=$this->org($r,$g,'hr.position.read');return JobPosition::where('organization_id',$o)->findOrFail($position);}
 public function store(Request $r,HrGate $g){$o=$this->org($r,$g,'hr.position.create');$d=$r->validate(['code'=>['required','string','max:40',Rule::unique('hr_job_positions')->where('organization_id',$o)],'title'=>'required|string|max:150','description'=>'nullable|string|max:5000']);return response()->json(JobPosition::create($d+['organization_id'=>$o]),201);}
 public function update(Request $r,HrGate $g,string $position){$o=$this->org($r,$g,'hr.position.update');$p=JobPosition::where('organization_id',$o)->findOrFail($position);$d=$r->validate(['code'=>['sometimes','required','string','max:40',Rule::unique('hr_job_positions')->where('organization_id',$o)->ignore($p->id)],'title'=>'sometimes|required|string|max:150','description'=>'sometimes|nullable|string|max:5000','active'=>'sometimes|boolean']);$p->update($d);return $p->fresh();}
 public function destroy(Request $r,HrGate $g,string $position){$o=$this->org($r,$g,'hr.position.delete');$p=JobPosition::where('organization_id',$o)->findOrFail($position);$p->update(['active'=>false]);return response()->noContent();}
}
