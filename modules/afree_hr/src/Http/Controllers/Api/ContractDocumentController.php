<?php

declare(strict_types=1);
namespace Afree\Hr\Http\Controllers\Api;
use Afree\Hr\Infrastructure\Models\Contract;
use Afree\Hr\Security\HrGate;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
final class ContractDocumentController extends Controller {
 public function upload(Request $r,HrGate $g,string $contract){$o=$r->attributes->get('organization_id');abort_unless(is_string($o)&&$g->allows((int)$r->user()->id,$o,'hr.contract.upload_document'),403);$c=Contract::where('organization_id',$o)->findOrFail($contract);$d=$r->validate(['document'=>['required','file','max:'.(int)config('hr.max_document_kb',10240),'mimes:pdf,png,jpg,jpeg,doc,docx']]);if($c->document_path)Storage::disk(config('hr.documents_disk','local'))->delete($c->document_path);$path=$d['document']->store(config('hr.documents_directory','hr/contracts').'/'.$o.'/'.$c->id,config('hr.documents_disk','local'));$c->update(['document_path'=>$path]);$this->audit($r,$o,$c,'upload');return response()->json(['message'=>'Document enregistré dans le stockage privé.'],201);}
 public function download(Request $r,HrGate $g,string $contract){$o=$r->attributes->get('organization_id');abort_unless(is_string($o)&&$g->allows((int)$r->user()->id,$o,'hr.contract.read_document'),403);$c=Contract::with('employee')->where('organization_id',$o)->findOrFail($contract);abort_unless($c->document_path,404);$this->audit($r,$o,$c,'download');return Storage::disk(config('hr.documents_disk','local'))->download($c->document_path,'contrat-'.$c->contract_number.'.'.pathinfo($c->document_path,PATHINFO_EXTENSION));}
 private function audit(Request $r,string $o,Contract $c,string $action):void{DB::table('hr_sensitive_access_logs')->insert(['organization_id'=>$o,'employee_id'=>$c->employee_id,'contract_id'=>$c->id,'actor_user_id'=>(int)$r->user()->id,'action'=>$action,'ip_address'=>$r->ip(),'user_agent'=>substr((string)$r->userAgent(),0,500),'created_at'=>now()]);}
}
