<?php
namespace App\Models\Endosos;
use Illuminate\Database\Eloquent\Model;
class EndosoContractCommission extends Model { protected $table = 'endoso_contract_commissions'; protected $guarded = []; protected $casts = ['fecha_vencimiento'=>'date']; }
