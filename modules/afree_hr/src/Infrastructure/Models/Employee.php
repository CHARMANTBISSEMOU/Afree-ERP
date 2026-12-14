<?php

declare(strict_types=1);
namespace Afree\Hr\Infrastructure\Models;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
final class Employee extends Model
{
    use HasUuids;
    use HasFactory;
    public const STATUS_ACTIVE = 'active';
    public const STATUS_TERMINATED = 'terminated';
    protected static function newFactory(): \Illuminate\Database\Eloquent\Factories\Factory { return \Afree\Hr\Database\Factories\EmployeeFactory::new(); }
    protected $table = 'hr_employees';
    protected $fillable = ['organization_id','employee_number','first_name','last_name','email','phone','birth_date','gender','address','hire_date','termination_date','status','job_position_id','user_id','notes','created_by','updated_by'];
    protected $casts = ['birth_date'=>'date','hire_date'=>'date','termination_date'=>'date'];
    public function position(): BelongsTo { return $this->belongsTo(JobPosition::class, 'job_position_id'); }
    public function contracts(): HasMany { return $this->hasMany(Contract::class, 'employee_id'); }
    public function getFullNameAttribute(): string { return trim($this->first_name.' '.$this->last_name); }
    public function isActive(): bool { return $this->status === self::STATUS_ACTIVE; }
}
