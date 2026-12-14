<?php

declare(strict_types=1);
namespace Afree\Hr\Infrastructure\Models;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
final class Contract extends Model
{
    use HasUuids;
    use HasFactory;
    public const STATUS_DRAFT='draft';
    public const STATUS_ACTIVE='active';
    public const STATUS_ENDED='ended';
    public const STATUS_CANCELLED='cancelled';
    protected $table = 'hr_contracts';
    protected static function newFactory(): \Illuminate\Database\Eloquent\Factories\Factory { return \Afree\Hr\Database\Factories\ContractFactory::new(); }
    protected $hidden = ['document_path'];
    protected $fillable = ['organization_id','employee_id','contract_number','contract_type','start_date','end_date','salary','currency','status','document_path','notes','created_by'];
    protected $casts = ['start_date'=>'date','end_date'=>'date','salary'=>'decimal:2'];
    public function employee(): BelongsTo { return $this->belongsTo(Employee::class, 'employee_id'); }
}
