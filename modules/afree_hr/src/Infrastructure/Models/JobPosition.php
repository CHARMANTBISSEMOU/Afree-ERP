<?php

declare(strict_types=1);
namespace Afree\Hr\Infrastructure\Models;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
final class JobPosition extends Model
{
    use HasUuids;
    use HasFactory;
    protected $table = 'hr_job_positions';
    protected static function newFactory(): \Illuminate\Database\Eloquent\Factories\Factory { return \Afree\Hr\Database\Factories\JobPositionFactory::new(); }
    protected $fillable = ['organization_id','code','title','description','active'];
    protected $casts = ['active'=>'boolean'];
    public function employees(): HasMany { return $this->hasMany(Employee::class, 'job_position_id'); }
}
