<?php

namespace Tests\Feature;

use App\Filament\Widgets\DispersaoCidade;
use App\Filament\Widgets\DispersaoIntegrado;
use App\Filament\Widgets\DispersaoMedia;
use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class DispersaoWidgetsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Schema::create('viagens', function (Blueprint $table): void {
            $table->id();
            $table->boolean('ignorar')->default(false);
            $table->decimal('km_rodado');
            $table->decimal('km_pago');
        });
        Schema::create('integrados', function (Blueprint $table): void {
            $table->id();
            $table->string('nome');
            $table->string('municipio');
        });
        Schema::create('cargas_viagem', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('viagem_id');
            $table->unsignedBigInteger('integrado_id');
            $table->decimal('km_dispersao');
        });

        DB::table('viagens')->insert([
            ['id' => 1, 'ignorar' => false, 'km_rodado' => 120, 'km_pago' => 100],
            ['id' => 2, 'ignorar' => true, 'km_rodado' => 900, 'km_pago' => 100],
        ]);
        DB::table('integrados')->insert([
            ['id' => 1, 'nome' => 'Integrado válido', 'municipio' => 'Cidade válida'],
            ['id' => 2, 'nome' => 'Integrado ignorado', 'municipio' => 'Cidade ignorada'],
        ]);
        DB::table('cargas_viagem')->insert([
            ['viagem_id' => 1, 'integrado_id' => 1, 'km_dispersao' => 20],
            ['viagem_id' => 2, 'integrado_id' => 2, 'km_dispersao' => 800],
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('cargas_viagem');
        Schema::dropIfExists('integrados');
        Schema::dropIfExists('viagens');

        parent::tearDown();
    }

    public function test_stats_use_the_current_ignore_flag_without_the_removed_column(): void
    {
        Livewire::test(DispersaoMedia::class)
            ->assertSee('120 km')
            ->assertSee('1 viagens desconsideradas')
            ->assertDontSee('1.020 km');
    }

    public function test_integrado_table_excludes_ignored_trips(): void
    {
        Livewire::test(DispersaoIntegrado::class)
            ->assertSee('Integrado válido')
            ->assertDontSee('Integrado ignorado');
    }

    public function test_city_table_excludes_ignored_trips(): void
    {
        Livewire::test(DispersaoCidade::class)
            ->assertSee('Cidade válida')
            ->assertDontSee('Cidade ignorada');
    }
}
