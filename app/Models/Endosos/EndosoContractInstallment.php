<?php
namespace App\Models\Endosos;
use Illuminate\Database\Eloquent\Model;
class EndosoContractInstallment extends Model { protected $table = 'endoso_contract_installments'; protected $guarded = []; protected $casts = ['fecha'=>'date']; }
