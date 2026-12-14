<?php

declare(strict_types=1);
namespace Afree\Hr\Http\Requests;
use Afree\Base\Tenancy\OrganizationContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
final class StoreEmployeeRequest extends FormRequest {
 public function authorize(): bool { $o=$this->attributes->get('organization_id'); return is_string($o)&&$this->user()&&app(OrganizationContext::class)->permits((int)$this->user()->id,$o,'hr.employee.create'); }
 public function rules(): array { $o=(string)$this->attributes->get('organization_id'); return ['employee_number'=>['required','string','max:40',Rule::unique('hr_employees')->where('organization_id',$o)],'first_name'=>'required|string|max:100','last_name'=>'required|string|max:100','email'=>['nullable','email','max:190',Rule::unique('hr_employees')->where('organization_id',$o)],'phone'=>'nullable|string|max:40','birth_date'=>'nullable|date|before:today','gender'=>'nullable|string|max:20','address'=>'nullable|string|max:255','hire_date'=>'required|date','job_position_id'=>['nullable','uuid',Rule::exists('hr_job_positions','id')->where('organization_id',$o)],'user_id'=>['nullable','integer',Rule::exists('base_memberships','user_id')->where('organization_id',$o)->where('active',true)],'notes'=>'nullable|string|max:10000']; }
}
