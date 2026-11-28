<?php
namespace App\Models\Endosos;
use Illuminate\Database\Eloquent\Model;
class EndosoContractObject extends Model { protected $table = 'endoso_contract_objects'; protected $guarded = []; protected $casts = ['object_data'=>'array']; }
