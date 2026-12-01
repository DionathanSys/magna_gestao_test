<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BonificacaoProdutoRegra extends Model
{
    protected $fillable = ['codigo', 'descricao', 'considerar', 'motivo'];

    protected $casts = ['considerar' => 'boolean'];
}
