<?php

declare(strict_types=1);
namespace Afree\Hr\Http\Requests;
use Afree\Base\Contracts\Services\UserDirectory;
use Afree\Base\Tenancy\OrganizationContext;
use Afree\Hr\Infrastructure\Models\Employee;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
final class UpdateEmployeeRequest extends FormRequest {
 public function authorize(): bool { $o=$this->attributes->get('organization_id'); return is_string($o)&&$this->user()&&app(OrganizationContext::class)->permits((int)$this->user()->id,$o,'hr.employee.update'); }
 public function rules(): array { $o=(string)$this->attributes->get('organization_id'); $employee=Employee::where('organization_id',$o)->findOrFail($this->route('employee')); return ['employee_number'=>['sometimes','required','string','max:40',Rule::unique('hr_employees')->where('organization_id',$o)->ignore($employee->id)],'first_name'=>'sometimes|required|string|max:100','last_name'=>'sometimes|required|string|max:100','email'=>['sometimes','nullable','email','max:190',Rule::unique('hr_employees')->where('organization_id',$o)->ignore($employee->id)],'phone'=>'sometimes|nullable|string|max:40','birth_date'=>'sometimes|nullable|date|before:today','gender'=>'sometimes|nullable|string|max:20','address'=>'sometimes|nullable|string|max:255','hire_date'=>'sometimes|required|date','job_position_id'=>['sometimes','nullable','uuid',Rule::exists('hr_job_positions','id')->where('organization_id',$o)],'user_id'=>['sometimes','nullable','bail','integer',static function ($attribute,$value,$fail) use ($o): void { if (!app(UserDirectory::class)->existsInOrganization($o,(int)$value)) { $fail('Le compte doit être un membre actif de cette organisation.'); } }],'notes'=>'sometimes|nullable|string|max:10000']; }
}
