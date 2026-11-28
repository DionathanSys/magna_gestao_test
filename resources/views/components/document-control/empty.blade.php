@props(['icon' => 'heroicon-o-inbox', 'title' => 'Nenhum registro no período', 'description' => 'Experimente selecionar outro intervalo de datas.'])
<div class="dc-empty">
    <span class="dc-empty-icon"><x-filament::icon :icon="$icon" /></span>
    <p>{{ $title }}</p>
    <span>{{ $description }}</span>
</div>
