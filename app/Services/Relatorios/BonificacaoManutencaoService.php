<?php

namespace App\Services\Relatorios;

use App\Models\BonificacaoProdutoRegra;
use App\Models\Veiculo;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;

class BonificacaoManutencaoService
{
    public function lerArquivos(string $manutencao, string $faturamento): array
    {
        $produtos = [];
        foreach ($this->linhas($manutencao, ['placa', 'codproduto', 'produto', 'vlrtotal']) as [$numero, $row]) {
            // O ERP termina o relatório com uma linha contendo apenas o total geral.
            if (blank($row['placa']) && blank($row['codproduto']) && blank($row['produto'])) {
                continue;
            }
            $placa = $this->placa($row['placa'], $numero);
            $codigo = trim((string) $row['codproduto']);
            if ($codigo === '' || strlen($codigo) > 100 || blank($row['produto'])) {
                $this->erro("Manutenção, linha {$numero}: informe código e descrição do produto (código com até 100 caracteres).");
            }
            $key = 'p:'.$codigo;
            $produtos[$key] ??= [
                'codigo' => $codigo,
                'descricao' => trim((string) $row['produto']),
                'grupo' => trim((string) ($row['grupoproduto'] ?? '')),
                'placas' => [],
                'lancamentos' => 0,
                'total' => 0,
            ];
            $valor = $this->centavos($row['vlrtotal'], "Manutenção, linha {$numero}");
            $produtos[$key]['total'] += $valor;
            $produtos[$key]['lancamentos']++;
            $produtos[$key]['placas'][$placa] = ($produtos[$key]['placas'][$placa] ?? 0) + $valor;
        }

        $receitas = [];
        foreach ($this->linhas($faturamento, ['placa', 'faturamento']) as [$numero, $row]) {
            if (blank($row['placa']) && preg_match('/^total/i', trim((string) ($row['faturamento'] ?? '')))) {
                continue;
            }
            $placa = $this->placa($row['placa'], $numero);
            if (array_key_exists($placa, $receitas)) {
                $this->erro("Faturamento, linha {$numero}: placa {$placa} repetida. Informe um único faturamento mensal por placa.");
            }
            $receitas[$placa] = $this->centavos($row['faturamento'], "Faturamento, linha {$numero}");
        }

        if ($produtos === [] || $receitas === []) {
            $this->erro('Os dois relatórios precisam conter dados.');
        }

        return ['produtos' => $produtos, 'faturamento' => $receitas];
    }

    public function analisar(array $dados): array
    {
        $regras = BonificacaoProdutoRegra::query()->get()->keyBy(fn ($regra) => 'p:'.$regra->codigo);
        $veiculos = Veiculo::query()->get(['id', 'placa', 'limite_manutencao_percentual'])
            ->keyBy(fn ($veiculo) => $this->normalizarPlaca($veiculo->placa));
        $produtos = [];
        $custos = [];
        foreach ($dados['produtos'] as $key => $produto) {
            $regra = $regras->get($key);
            $produto['classificacao'] = $regra === null ? 'novo' : ($regra->considerar ? 'considerar' : 'desconsiderar');
            $produto['motivo'] = $regra?->motivo;
            $produtos[$key] = $produto;
            foreach ($produto['placas'] as $placa => $valor) {
                $custos[$placa] ??= ['total' => 0, 'considerado' => 0];
                $custos[$placa]['total'] += $valor;
                if ($regra?->considerar !== false) {
                    $custos[$placa]['considerado'] += $valor;
                }
            }
        }

        $placas = array_unique([...array_keys($custos), ...array_keys($dados['faturamento'])]);
        sort($placas);
        $resultados = [];
        foreach ($placas as $placa) {
            $veiculo = $veiculos->get($placa);
            $custo = $custos[$placa]['considerado'] ?? 0;
            $receita = $dados['faturamento'][$placa] ?? null;
            $limite = $veiculo?->limite_manutencao_percentual;
            $percentual = $receita > 0 ? ($custo / 3 / $receita) * 100 : null;
            $pendencias = [];
            if (! $veiculo) {
                $pendencias[] = 'Veículo não cadastrado';
            } elseif ($limite === null) {
                $pendencias[] = 'Sem limite configurado';
            }
            if ($receita === null) {
                $pendencias[] = 'Sem faturamento informado';
            } elseif ($receita <= 0) {
                $pendencias[] = 'Faturamento zerado ou negativo';
            }
            if (! isset($custos[$placa])) {
                $pendencias[] = 'Sem itens no relatório de manutenção';
            }
            // Compara sem arredondar o percentual exibido nem a média mensal.
            $bonificacao = $pendencias === []
                ? $custo * 10000 <= $receita * 3 * (int) round((float) $limite * 100)
                : null;
            $resultados[] = [
                'placa' => $placa, 'total' => $custos[$placa]['total'] ?? 0,
                'considerado' => $custo, 'media' => $custo / 3,
                'faturamento' => $receita, 'percentual' => $percentual,
                'limite' => $limite, 'bonificacao' => $bonificacao,
                'pendencias' => $pendencias,
            ];
        }

        return [
            'produtos' => $produtos, 'veiculos' => $resultados,
            'total' => array_sum(array_column($produtos, 'total')),
            'considerado' => array_sum(array_column($resultados, 'considerado')),
            'novos' => count(array_filter($produtos, fn ($p) => $p['classificacao'] === 'novo')),
            'aprovados' => count(array_filter($resultados, fn ($v) => $v['bonificacao'] === true)),
            'reprovados' => count(array_filter($resultados, fn ($v) => $v['bonificacao'] === false)),
            'pendentes' => count(array_filter($resultados, fn ($v) => $v['bonificacao'] === null)),
        ];
    }

    private function linhas(string $path, array $obrigatorias): \Generator
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $book = $reader->load($path);
        try {
            $sheet = $book->getSheet(0);
            if ($sheet->getHighestDataRow() > 50000 || Coordinate::columnIndexFromString($sheet->getHighestDataColumn()) > 100) {
                $this->erro('O relatório deve ter até 50.000 linhas e 100 colunas.');
            }
            $cabecalho = null;
            foreach ($sheet->getRowIterator() as $numero => $linha) {
                $values = [];
                $cells = $linha->getCellIterator();
                $cells->setIterateOnlyExistingCells(false);
                foreach ($cells as $cell) {
                    $values[] = $cell->getValue();
                }
                if ($cabecalho === null) {
                    $nomes = array_map(fn ($v) => preg_replace('/[^a-z0-9]/', '', Str::ascii(mb_strtolower((string) $v))), $values);
                    if (array_diff($obrigatorias, $nomes) === []) {
                        $cabecalho = $nomes;
                    } elseif ($numero >= 30) {
                        break;
                    }

                    continue;
                }
                if (count(array_filter($values, fn ($v) => $v !== null && $v !== '')) === 0) {
                    continue;
                }
                $row = [];
                foreach ($cabecalho as $index => $nome) {
                    if ($nome !== '') {
                        $row[$nome] = $values[$index] ?? null;
                    }
                }
                yield [$numero, $row];
            }
            if ($cabecalho === null) {
                $this->erro('Cabeçalho não encontrado nas primeiras 30 linhas. Colunas necessárias: '.implode(', ', $obrigatorias).'.');
            }
        } finally {
            $book->disconnectWorksheets();
        }
    }

    private function centavos(mixed $valor, string $contexto): int
    {
        if (is_string($valor)) {
            $valor = str_replace(['R$', ' ', "\xc2\xa0"], '', trim($valor));
            if (str_contains($valor, ',')) {
                $valor = str_replace(',', '.', str_replace('.', '', $valor));
            }
        }
        if (! is_numeric($valor) || ! is_finite((float) $valor) || abs((float) $valor) > 1000000000) {
            $this->erro("{$contexto}: valor monetário inválido.");
        }

        return (int) round((float) $valor * 100);
    }

    private function normalizarPlaca(string $placa): string
    {
        return preg_replace('/[^A-Z0-9]/', '', strtoupper($placa));
    }

    private function placa(mixed $valor, int $linha): string
    {
        $placa = $this->normalizarPlaca((string) $valor);
        if (! preg_match('/^[A-Z]{3}[0-9][A-Z0-9][0-9]{2}$/', $placa)) {
            $this->erro("Linha {$linha}: placa inválida ou ausente.");
        }

        return $placa;
    }

    private function erro(string $mensagem): never
    {
        throw ValidationException::withMessages(['data.manutencao' => $mensagem]);
    }
}
