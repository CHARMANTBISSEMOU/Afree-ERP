<?php

declare(strict_types=1);
namespace Afree\Hr\Http\Requests;
use Afree\Base\Tenancy\OrganizationContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
final class StoreContractRequest extends FormRequest {
 public function authorize(): bool { $o=$this->attributes->get('organization_id'); return is_string($o)&&$this->user()&&app(OrganizationContext::class)->permits((int)$this->user()->id,$o,'hr.contract.create'); }
 public function rules(): array { $o=(string)$this->attributes->get('organization_id'); return ['employee_id'=>['required','uuid',Rule::exists('hr_employees','id')->where('organization_id',$o)],'contract_number'=>['required','string','max:50',Rule::unique('hr_contracts')->where('organization_id',$o)],'contract_type'=>'required|in:permanent,fixed_term,temporary,internship,consulting','start_date'=>'required|date','end_date'=>'nullable|date|after_or_equal:start_date','salary'=>'nullable|numeric|min:0','currency'=>'required|string|size:3','status'=>'sometimes|in:draft,active,ended,cancelled','notes'=>'nullable|string|max:10000']; }
}
