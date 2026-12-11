<?php
session_start();
if (!isset($_SESSION['usuario_id'])) {
    header("Location: login.php");
    exit();
}
include "../database.php";
require_once __DIR__ . "/config.php";
require_once __DIR__ . "/helpers/AppHelper.php";
require_once __DIR__ . "/helpers/FiscalCatalogHelper.php";
require_once __DIR__ . "/helpers/SaasProvisionerHelper.php";

$id_recorrencia = $_GET['id'] ?? null;
// Pre-fill client ID if coming from client details
$pre_cliente_id = $_GET['cliente_id'] ?? null;

$contrato = null;
$is_edit = false;

$cnaesCatalog = FiscalCatalogHelper::getCnaes();
$atividadesCatalog = FiscalCatalogHelper::getAtividades();

$link = DBConnect();

// Fetch Clients for Dropdown
$clientes = [];
$query_clientes = "SELECT id_cliente, nome FROM Clientes ORDER BY nome ASC";
$result_clientes = DBExecute($link, $query_clientes);
while ($row = mysqli_fetch_assoc($result_clientes))
    $clientes[] = $row;

$pix_recorrencia = null;
if ($id_recorrencia) {
    $id_safe = mysqli_real_escape_string($link, $id_recorrencia);
    $query = "SELECT * FROM Recorrencias WHERE id_recorrencia = '$id_safe'";
    $result = DBExecute($link, $query);
    if ($result && mysqli_num_rows($result) > 0) {
        $contrato = mysqli_fetch_assoc($result);
        $is_edit = true;

        // Buscar dados do Pix Automático (PixRecorrencias)
        $query_pix = "SELECT * FROM PixRecorrencias WHERE id_recorrencia = '$id_safe' ORDER BY FIELD(status, 'APROVADA', 'PENDENTE', 'CRIADA', 'REJEITADA', 'CANCELADA'), id_pix_recorrencia DESC LIMIT 1";
        $res_pix = DBExecute($link, $query_pix);
        if ($res_pix && mysqli_num_rows($res_pix) > 0) {
            $pix_recorrencia = mysqli_fetch_assoc($res_pix);
        }

        // Buscar dados da Instância SaaS (saas_tenants)
        $saas_tenant = SaasProvisionerHelper::getTenantByRecorrencia((int)$id_safe, $link);
    }
}

$currentTipoCobranca = $contrato['tipo_cobranca'] ?? 'COMERCIAL';
$currentMotivoCortesia = $contrato['motivo_cortesia'] ?? '';

// Fetch Services for Dropdown (apenas serviços ativos ou o serviço vinculado ao contrato em edição)
$servicos = [];
$current_servico_id = $contrato['id_servico'] ?? 0;
$filtro_servicos = "(ativo = 1 OR ativo IS NULL" . ($current_servico_id ? " OR id_servico = '$current_servico_id'" : "") . ")";
$query_servicos = "SELECT id_servico, nome_servico, valor_sugerido, COALESCE(ativo, 1) as ativo, COALESCE(tipo_servico, 'PADRAO') as tipo_servico, saas_default_image, saas_default_readiness_path, saas_default_memory, saas_default_cpu FROM Servicos WHERE $filtro_servicos ORDER BY nome_servico ASC";
$result_servicos = DBExecute($link, $query_servicos);
if ($result_servicos) {
    while ($row = mysqli_fetch_assoc($result_servicos))
        $servicos[] = $row;
}

DBClose($link);
?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <title>
        <?= $is_edit ? 'Editar Contrato' : 'Novo Contrato' ?> - Dinovatech
    </title>
    <?php include 'components/layout_head.php'; ?>
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <style>
        .select2-container .select2-selection--single {
            height: 50px !important;
            border-color: #d1d5db !important;
            border-radius: 0.5rem !important;
            padding-top: 10px;
        }

        .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: 48px !important;
        }

        .tabs-nav {
            display: flex;
            gap: 0.5rem;
            background-color: #f3f4f6;
            padding: 0.25rem;
            border-radius: 0.5rem;
            margin-bottom: 1.5rem;
        }

        .tab-btn {
            flex: 1;
            padding: 0.625rem 1rem;
            font-size: 0.875rem;
            font-weight: 500;
            color: #6b7280;
            border-radius: 0.375rem;
            transition: all 0.2s ease-in-out;
            text-align: center;
            border: none;
            background: transparent;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .tab-btn:hover {
            color: #374151;
            background-color: #e5e7eb;
        }

        .tab-btn.active {
            color: #0e7490;
            background-color: #ffffff;
            box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            font-weight: 700;
        }
    </style>
    <!-- TinyMCE -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/tinymce/6.8.2/tinymce.min.js" referrerpolicy="origin"></script>
</head>

<body class="bg-gray-50 flex">

    <?php include 'components/sidebar.php'; ?>

    <div class="flex-1 flex flex-col lg:ml-64 min-h-screen transition-all duration-300">
        <main class="flex-1 p-6 mt-16 lg:mt-0">

            <div class="max-w-4xl mx-auto">
                <div class="flex items-center justify-between mb-6">
                    <div class="flex items-center">
                        <a href="contratos.php" class="mr-4 text-gray-500 hover:text-gray-700">
                            <span class="material-icons">arrow_back</span>
                        </a>
                        <h2 class="text-3xl font-bold text-gray-800">
                            <?= $is_edit ? 'Editar Contrato' : 'Novo Contrato' ?>
                        </h2>
                    </div>
                </div>

                <!-- Tabs Navigation -->
                <div class="tabs-nav">
                    <button type="button" class="tab-btn active" onclick="openTab('dados')">
                        <span class="material-icons text-sm align-middle mr-1">edit_document</span> Dados do Contrato
                    </button>
                    <?php if ($is_edit): ?>
                        <button type="button" class="tab-btn" onclick="openTab('pix_automatico')">
                            <span class="material-icons text-sm align-middle mr-1">bolt</span> Pix Automático
                            <?php if ($pix_recorrencia && $pix_recorrencia['status'] === 'APROVADA'): ?>
                                <span class="ml-1.5 px-2 py-0.5 text-xs bg-green-100 text-green-800 rounded-full font-bold">Ativo</span>
                            <?php elseif ($pix_recorrencia && $pix_recorrencia['status'] === 'PENDENTE'): ?>
                                <span class="ml-1.5 px-2 py-0.5 text-xs bg-yellow-100 text-yellow-800 rounded-full font-bold">Pendente</span>
                            <?php endif; ?>
                        </button>
                        <button type="button" class="tab-btn" onclick="openTab('documentos')">
                            <span class="material-icons text-sm align-middle mr-1">description</span> Documentos / Contratos
                        </button>
                    <?php endif; ?>
                </div>

                <!-- TAB 1: DADOS DO CONTRATO -->
                <div id="tab-dados" class="tab-content">
                    <div class="bg-white p-8 rounded-xl shadow-sm border border-gray-100">
                        <form id="contratoForm">
                            <input type="hidden" name="action"
                                value="<?= $is_edit ? 'editar_recorrencia' : 'vincular_recorrencia' ?>">
                            <?php if ($is_edit): ?>
                                <input type="hidden" name="id_recorrencia" value="<?= $id_recorrencia ?>">
                            <?php endif; ?>

                            <div class="space-y-6">

                                <div>
                                    <label for="id_cliente"
                                        class="block text-sm font-medium text-gray-700 mb-1">Cliente</label>
                                    <select id="id_cliente" name="id_cliente" required
                                        class="w-full p-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-cyan-500 transition bg-white select2-enable">
                                        <option value="">Selecione um cliente...</option>
                                        <?php foreach ($clientes as $c): ?>
                                            <option value="<?= $c['id_cliente'] ?>" <?= ($contrato['id_cliente'] ?? $pre_cliente_id) == $c['id_cliente'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($c['nome']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div>
                                    <label for="id_servico"
                                        class="block text-sm font-medium text-gray-700 mb-1">Serviço</label>
                                    <select id="id_servico" name="id_servico" required
                                        class="w-full p-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-cyan-500 transition bg-white"
                                        onchange="updateValorSugerido(); verificarServicoSaas();">
                                        <option value="">Selecione um serviço...</option>
                                        <?php foreach ($servicos as $s): ?>
                                            <option value="<?= $s['id_servico'] ?>" 
                                                data-valor="<?= $s['valor_sugerido'] ?>"
                                                data-tipo="<?= $s['tipo_servico'] ?? 'PADRAO' ?>"
                                                data-image="<?= htmlspecialchars($s['saas_default_image'] ?? 'dinovatech:latest') ?>"
                                                data-readiness="<?= htmlspecialchars($s['saas_default_readiness_path'] ?? '/dinovatech/login.php') ?>"
                                                data-memory="<?= htmlspecialchars($s['saas_default_memory'] ?? '128Mi') ?>"
                                                data-cpu="<?= htmlspecialchars($s['saas_default_cpu'] ?? '250m') ?>"
                                                <?= ($contrato['id_servico'] ?? '') == $s['id_servico'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($s['nome_servico']) ?><?= ($s['tipo_servico'] ?? '') === 'SAAS_INSTANCE' ? ' ☁️ (SaaS K3s)' : '' ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <!-- SELETOR DE MODALIDADE DE COBRANÇA (COMERCIAL / CORTESIA / TESTE) -->
                                <div class="border border-slate-200 rounded-xl p-5 bg-gradient-to-br from-slate-50 to-white shadow-xs">
                                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-3">
                                        <div>
                                            <label class="block text-sm font-bold text-gray-800 flex items-center gap-1.5">
                                                <span class="material-icons text-cyan-600 text-lg">verified_user</span>
                                                Modalidade de Cobrança do Contrato
                                            </label>
                                            <p class="text-xs text-gray-500">Defina se este contrato gerará faturas financeiras normais ou se é uma cortesia/teste sem cobrança.</p>
                                        </div>
                                        <span id="badge-tipo-cobranca" class="self-start sm:self-auto px-2.5 py-1 text-xs font-bold rounded-full bg-cyan-100 text-cyan-800 border border-cyan-200">
                                            <?= $currentTipoCobranca === 'CORTESIA' ? '🎁 Cortesia (Isento)' : ($currentTipoCobranca === 'TESTE' ? '🧪 Teste / Trial' : '💳 Comercial') ?>
                                        </span>
                                    </div>

                                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                                        <!-- COMERCIAL -->
                                        <label class="cursor-pointer border-2 rounded-xl p-3.5 flex flex-col justify-between transition-all duration-200 hover:border-cyan-400 bg-white" id="card-modalidade-comercial">
                                            <div class="flex items-start justify-between">
                                                <div class="flex items-center gap-2">
                                                    <span class="p-2 rounded-lg bg-cyan-50 text-cyan-700">
                                                        <span class="material-icons text-base">credit_card</span>
                                                    </span>
                                                    <div>
                                                        <span class="block text-sm font-bold text-gray-900">Comercial</span>
                                                        <span class="text-[11px] text-gray-500">Cobrança regular</span>
                                                    </div>
                                                </div>
                                                <input type="radio" name="tipo_cobranca" value="COMERCIAL" <?= $currentTipoCobranca === 'COMERCIAL' ? 'checked' : '' ?> onchange="atualizarModalidadeCobranca(this.value)" class="text-cyan-600 focus:ring-cyan-500 mt-1">
                                            </div>
                                            <p class="text-[11px] text-gray-500 mt-2">Gera faturas mensais automáticas e integra ao faturamento e MRR.</p>
                                        </label>

                                        <!-- CORTESIA -->
                                        <label class="cursor-pointer border-2 rounded-xl p-3.5 flex flex-col justify-between transition-all duration-200 hover:border-emerald-400 bg-white" id="card-modalidade-cortesia">
                                            <div class="flex items-start justify-between">
                                                <div class="flex items-center gap-2">
                                                    <span class="p-2 rounded-lg bg-emerald-50 text-emerald-700">
                                                        <span class="material-icons text-base">card_giftcard</span>
                                                    </span>
                                                    <div>
                                                        <span class="block text-sm font-bold text-gray-900">Cortesia 🎁</span>
                                                        <span class="text-[11px] text-emerald-700 font-semibold">100% Isento</span>
                                                    </div>
                                                </div>
                                                <input type="radio" name="tipo_cobranca" value="CORTESIA" <?= $currentTipoCobranca === 'CORTESIA' ? 'checked' : '' ?> onchange="atualizarModalidadeCobranca(this.value)" class="text-emerald-600 focus:ring-emerald-500 mt-1">
                                            </div>
                                            <p class="text-[11px] text-gray-500 mt-2">Sem faturas nem cobranças. Ideal para parceiros, SaaS cortesia ou permutas.</p>
                                        </label>

                                        <!-- TESTE / TRIAL -->
                                        <label class="cursor-pointer border-2 rounded-xl p-3.5 flex flex-col justify-between transition-all duration-200 hover:border-amber-400 bg-white" id="card-modalidade-teste">
                                            <div class="flex items-start justify-between">
                                                <div class="flex items-center gap-2">
                                                    <span class="p-2 rounded-lg bg-amber-50 text-amber-700">
                                                        <span class="material-icons text-base">science</span>
                                                    </span>
                                                    <div>
                                                        <span class="block text-sm font-bold text-gray-900">Teste / Trial 🧪</span>
                                                        <span class="text-[11px] text-amber-700 font-semibold">Degustação</span>
                                                    </div>
                                                </div>
                                                <input type="radio" name="tipo_cobranca" value="TESTE" <?= $currentTipoCobranca === 'TESTE' ? 'checked' : '' ?> onchange="atualizarModalidadeCobranca(this.value)" class="text-amber-600 focus:ring-amber-500 mt-1">
                                            </div>
                                            <p class="text-[11px] text-gray-500 mt-2">Demonstração de SaaS por tempo determinado sem gerar cobranças financeiras.</p>
                                        </label>
                                    </div>

                                    <!-- CAMPO DE JUSTIFICATIVA E ALERTA CONTEXTUAL (CORTESIA / TESTE) -->
                                    <div id="container-motivo-cortesia" class="<?= in_array($currentTipoCobranca, ['CORTESIA', 'TESTE']) ? '' : 'hidden' ?> mt-4 pt-4 border-t border-slate-200/80">
                                        <div id="alerta-isencao-faturamento" class="p-3 rounded-lg text-xs flex items-start gap-2 mb-3 bg-emerald-50 border border-emerald-200 text-emerald-900">
                                            <span class="material-icons text-emerald-600 text-sm mt-0.5">info</span>
                                            <div>
                                                <strong>Atenção à Isenção de Cobrança:</strong>
                                                <span id="texto-explicacao-isencao">Este contrato está configurado como isento. O sistema NÃO gerará faturas financeiras nem débitos de Pix Automático para este cliente. Caso haja Pod SaaS K3s vinculado, ele funcionará normalmente sem bloqueio.</span>
                                            </div>
                                        </div>

                                        <div>
                                            <label for="motivo_cortesia" class="block text-xs font-semibold text-gray-700 mb-1">
                                                Justificativa / Motivo da Cortesia ou Teste (Opcional):
                                            </label>
                                            <input type="text" id="motivo_cortesia" name="motivo_cortesia" value="<?= htmlspecialchars($currentMotivoCortesia) ?>"
                                                placeholder="Ex: Parceria comercial, Degustação piloto de 15 dias, Homologação SaaS K3s"
                                                class="w-full p-2.5 text-xs border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-cyan-500 bg-white">
                                        </div>
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <div class="flex items-center justify-between mb-1">
                                            <label for="valor_sugerido_recorrencia"
                                                class="block text-sm font-medium text-gray-700">Valor Recorrente (R$)</label>
                                            <span id="label-aviso-valor" class="text-[11px] text-gray-500"></span>
                                        </div>
                                        <input type="number" id="valor_sugerido_recorrencia"
                                            name="valor_sugerido_recorrencia" step="0.01" min="0"
                                            value="<?= $contrato['valor_sugerido_recorrencia'] ?? '' ?>" required
                                            class="w-full p-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-cyan-500 transition">
                                        <p class="text-[10px] text-gray-400 mt-1" id="dica-valor-cortesia">Para Cortesia/Teste, você pode informar 0,00 ou registrar o valor de tabela como referência.</p>
                                    </div>
                                    <div>
                                        <label for="quantidade"
                                            class="block text-sm font-medium text-gray-700 mb-1">Quantidade</label>
                                        <input type="number" id="quantidade" name="quantidade" min="1"
                                            value="<?= $contrato['quantidade'] ?? '1' ?>" required
                                            class="w-full p-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-cyan-500 transition">
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <label for="tipo_periodo"
                                            class="block text-sm font-medium text-gray-700 mb-1">Periodicidade</label>
                                        <select id="tipo_periodo" name="tipo_periodo" required
                                            class="w-full p-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-cyan-500 transition bg-white">
                                            <option value="mensal" <?= ($contrato['tipo_periodo'] ?? '') == 'mensal' ? 'selected' : '' ?>>Mensal</option>
                                            <option value="anual" <?= ($contrato['tipo_periodo'] ?? '') == 'anual' ? 'selected' : '' ?>>Anual</option>
                                            <option value="semanal" <?= ($contrato['tipo_periodo'] ?? '') == 'semanal' ? 'selected' : '' ?>>Semanal</option>
                                            <option value="diario" <?= ($contrato['tipo_periodo'] ?? '') == 'diario' ? 'selected' : '' ?>>Diário</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label for="intervalo"
                                            class="block text-sm font-medium text-gray-700 mb-1">Intervalo (a
                                            cada)</label>
                                        <input type="number" id="intervalo" name="intervalo" min="1"
                                            value="<?= $contrato['intervalo'] ?? '1' ?>" required
                                            class="w-full p-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-cyan-500 transition">
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                                    <div>
                                        <label for="data_inicio_cobranca"
                                            class="block text-sm font-medium text-gray-700 mb-1">Data Início</label>
                                        <input type="date" id="data_inicio_cobranca" name="data_inicio_cobranca"
                                            value="<?= $contrato['data_inicio_cobranca'] ?? date('Y-m-d') ?>" required
                                            class="w-full p-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-cyan-500 transition">
                                    </div>
                                    <div>
                                        <div class="flex items-center justify-between mb-1">
                                            <label for="data_fim_cobranca" class="block text-sm font-medium text-gray-700">Data Fim</label>
                                            <span class="text-[10px] text-gray-400 font-normal">(Opcional)</span>
                                        </div>
                                        <input type="date" id="data_fim_cobranca" name="data_fim_cobranca"
                                            value="<?= $contrato['data_fim_cobranca'] ?? '' ?>"
                                            class="w-full p-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-cyan-500 transition">
                                        <div id="atalhos-dias-teste" class="<?= $currentTipoCobranca === 'TESTE' ? '' : 'hidden' ?> flex items-center gap-1.5 mt-1.5">
                                            <span class="text-[10px] text-gray-400 font-semibold">Prazo:</span>
                                            <button type="button" onclick="adicionarDiasFim(7)" class="px-2 py-0.5 text-[10px] font-bold bg-amber-50 hover:bg-amber-100 text-amber-700 border border-amber-200 rounded transition">+7 dias</button>
                                            <button type="button" onclick="adicionarDiasFim(15)" class="px-2 py-0.5 text-[10px] font-bold bg-amber-50 hover:bg-amber-100 text-amber-700 border border-amber-200 rounded transition">+15 dias</button>
                                            <button type="button" onclick="adicionarDiasFim(30)" class="px-2 py-0.5 text-[10px] font-bold bg-amber-50 hover:bg-amber-100 text-amber-700 border border-amber-200 rounded transition">+30 dias</button>
                                        </div>
                                    </div>
                                    <div>
                                        <label for="dia_vencimento"
                                            class="block text-sm font-medium text-gray-700 mb-1">Dia do Vencimento</label>
                                        <input type="number" id="dia_vencimento" name="dia_vencimento" min="1" max="31"
                                            placeholder="Ex: 10 (Padrão: dia de início)"
                                            value="<?= $contrato['dia_vencimento'] ?? '' ?>"
                                            class="w-full p-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-cyan-500 transition"
                                            title="Dia do mês em que a fatura vencerá (1 a 31)">
                                        <p class="text-[10px] text-gray-400 mt-1" id="aviso-vencimento-cortesia">Apenas para contratos com cobrança ativa.</p>
                                    </div>
                                </div>

                                <!-- SEÇÃO DE CONFIGURAÇÃO DA INSTÂNCIA SAAS (K3S) -->
                                <div id="secao_saas_container" class="<?= (!empty($saas_tenant)) ? '' : 'hidden' ?> border-t-2 border-purple-200 pt-6 mt-6">
                                    <div class="bg-gradient-to-r from-purple-900 to-indigo-900 rounded-2xl p-6 text-white shadow-lg mb-6">
                                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                                            <div>
                                                <div class="flex items-center gap-2">
                                                    <span class="p-2 bg-white/10 rounded-lg text-purple-200">
                                                        <span class="material-icons text-xl">cloud_sync</span>
                                                    </span>
                                                    <h3 class="text-xl font-bold">Instância SaaS Dedicada (Cluster K3s)</h3>
                                                </div>
                                                <p class="text-xs text-purple-200 mt-1">Este serviço provisiona um Pod isolado, subdomínio e banco de dados MariaDB exclusivo para este cliente.</p>
                                            </div>
                                            
                                            <?php if (!empty($saas_tenant)): ?>
                                                <div class="flex items-center gap-2">
                                                    <?php
                                                    $statusPod = $saas_tenant['status_pod'] ?? 'PENDING';
                                                    $badgeBg = 'bg-amber-500/20 text-amber-300 border-amber-500/30';
                                                    if ($statusPod === 'RUNNING') $badgeBg = 'bg-emerald-500/20 text-emerald-300 border-emerald-500/30';
                                                    if ($statusPod === 'SUSPENDED') $badgeBg = 'bg-rose-500/20 text-rose-300 border-rose-500/30';
                                                    ?>
                                                    <span id="badgePodStatus" class="px-3 py-1.5 rounded-full text-xs font-bold border <?= $badgeBg ?> flex items-center gap-1.5">
                                                        <span class="w-2 h-2 rounded-full <?= $statusPod === 'RUNNING' ? 'bg-emerald-400 animate-pulse' : ($statusPod === 'SUSPENDED' ? 'bg-rose-400' : 'bg-amber-400') ?>"></span>
                                                        POD: <?= $statusPod ?>
                                                    </span>
                                                </div>
                                            <?php endif; ?>
                                        </div>

                                        <?php if (!empty($saas_tenant)): ?>
                                            <div class="mt-4 pt-4 border-t border-purple-800/60 flex flex-wrap items-center justify-between gap-3 text-xs">
                                                <div class="flex items-center gap-2">
                                                    <span class="text-purple-300">URL de Acesso:</span>
                                                    <a href="http://<?= htmlspecialchars($saas_tenant['subdominio']) ?>" target="_blank" class="font-mono font-bold text-cyan-300 hover:underline flex items-center gap-1">
                                                        http://<?= htmlspecialchars($saas_tenant['subdominio']) ?>
                                                        <span class="material-icons text-xs">open_in_new</span>
                                                    </a>
                                                </div>
                                                <div class="flex items-center gap-2">
                                                    <button type="button" id="btnProvisionarPod" onclick="dispararProvisionamentoPod(<?= (int)$saas_tenant['id_tenant'] ?>)" class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-lg transition flex items-center gap-1 shadow-sm">
                                                        <span class="material-icons text-xs">play_arrow</span> Provisionar / Atualizar Pod
                                                    </button>
                                                    <?php if (($saas_tenant['status_pod'] ?? '') === 'RUNNING'): ?>
                                                        <button type="button" id="btnSuspenderPod" onclick="alterarEscalaPod(<?= (int)$saas_tenant['id_tenant'] ?>, 0)" class="px-3 py-1.5 bg-rose-600 hover:bg-rose-700 text-white font-bold rounded-lg transition flex items-center gap-1 shadow-sm">
                                                            <span class="material-icons text-xs">pause</span> Suspender
                                                        </button>
                                                    <?php elseif (($saas_tenant['status_pod'] ?? '') === 'SUSPENDED'): ?>
                                                        <button type="button" id="btnReativarPod" onclick="alterarEscalaPod(<?= (int)$saas_tenant['id_tenant'] ?>, 1)" class="px-3 py-1.5 bg-teal-600 hover:bg-teal-700 text-white font-bold rounded-lg transition flex items-center gap-1 shadow-sm">
                                                            <span class="material-icons text-xs">play_arrow</span> Reativar
                                                        </button>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                    </div>

                                    <!-- Campos de Configuração do Tenant -->
                                    <div class="bg-purple-50/50 border border-purple-200 rounded-2xl p-6 space-y-4">
                                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                            <div>
                                                <label for="saas_slug_instancia" class="block text-xs font-bold text-gray-700 mb-1">
                                                    Slug da Instância (Identificador K3s) <span class="text-rose-500">*</span>
                                                </label>
                                                <div class="flex items-center gap-2">
                                                    <input type="text" id="saas_slug_instancia" name="saas_slug_instancia"
                                                        value="<?= htmlspecialchars($saas_tenant['slug_instancia'] ?? '') ?>"
                                                        placeholder="Ex: clinica-alfa"
                                                        class="w-full p-2.5 text-xs font-mono font-bold border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500"
                                                        oninput="atualizarSugestoesSaaS(this.value)">
                                                    <button type="button" onclick="gerarSlugDoCliente()" class="px-3 py-2.5 bg-purple-100 hover:bg-purple-200 text-purple-800 text-xs font-semibold rounded-lg whitespace-nowrap transition">
                                                        Sugerir
                                                    </button>
                                                </div>
                                                <span class="text-[10px] text-gray-500">Namespace K3s: <code id="preview_ns" class="text-purple-700 font-mono">tenant-<?= htmlspecialchars($saas_tenant['slug_instancia'] ?? 'slug') ?></code></span>
                                            </div>

                                            <div>
                                                <label for="saas_subdominio" class="block text-xs font-bold text-gray-700 mb-1">
                                                    Subdomínio Principal (Caddy Ingress) <span class="text-rose-500">*</span>
                                                </label>
                                                <input type="text" id="saas_subdominio" name="saas_subdominio"
                                                    value="<?= htmlspecialchars($saas_tenant['subdominio'] ?? '') ?>"
                                                    placeholder="Ex: alfa.dinovatech.com.br"
                                                    class="w-full p-2.5 text-xs font-mono border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500">
                                                <span class="text-[10px] text-gray-500">Subdomínio público com SSL Let's Encrypt</span>
                                            </div>
                                        </div>

                                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                            <div>
                                                <label for="saas_dominio_customizado" class="block text-xs font-bold text-gray-700 mb-1">
                                                    Domínio Próprio (CNAME)
                                                </label>
                                                <input type="text" id="saas_dominio_customizado" name="saas_dominio_customizado"
                                                    value="<?= htmlspecialchars($saas_tenant['dominio_customizado'] ?? '') ?>"
                                                    placeholder="Ex: sistema.clinicavet.com.br"
                                                    class="w-full p-2.5 text-xs font-mono border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500">
                                                <span class="text-[10px] text-gray-500">Opcional. Caddy emitirá On-Demand TLS</span>
                                            </div>

                                            <div>
                                                <label for="saas_versao_imagem" class="block text-xs font-bold text-gray-700 mb-1">
                                                    Imagem Docker
                                                </label>
                                                <input type="text" id="saas_versao_imagem" name="saas_versao_imagem"
                                                    value="<?= htmlspecialchars($saas_tenant['versao_imagem'] ?? 'dinovatech:latest') ?>"
                                                    class="w-full p-2.5 text-xs font-mono border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500">
                                            </div>

                                            <div class="grid grid-cols-2 gap-2">
                                                <div>
                                                    <label for="saas_limite_memoria" class="block text-xs font-bold text-gray-700 mb-1">Memória</label>
                                                    <input type="text" id="saas_limite_memoria" name="saas_limite_memoria"
                                                        value="<?= htmlspecialchars($saas_tenant['limite_memoria'] ?? '128Mi') ?>"
                                                        class="w-full p-2.5 text-xs font-mono border border-gray-300 rounded-lg">
                                                </div>
                                                <div>
                                                    <label for="saas_limite_cpu" class="block text-xs font-bold text-gray-700 mb-1">CPU</label>
                                                    <input type="text" id="saas_limite_cpu" name="saas_limite_cpu"
                                                        value="<?= htmlspecialchars($saas_tenant['limite_cpu'] ?? '250m') ?>"
                                                        class="w-full p-2.5 text-xs font-mono border border-gray-300 rounded-lg">
                                                </div>
                                            </div>
                                        </div>

                                        <div>
                                            <label for="saas_readiness_path" class="block text-xs font-bold text-gray-700 mb-1">
                                                Path do Readiness Probe (Healthcheck K3s)
                                            </label>
                                            <input type="text" id="saas_readiness_path" name="saas_readiness_path"
                                                value="<?= htmlspecialchars($saas_tenant['readiness_path'] ?? '/dinovatech/login.php') ?>"
                                                placeholder="Ex: /dinovatech/login.php ou /health"
                                                class="w-full p-2.5 text-xs font-mono border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500">
                                            <span class="text-[10px] text-gray-500">Caminho HTTP (porta 80) que o K3s consulta para considerar o Pod pronto (Ready). Altere caso utilize uma imagem diferente do Dinovatech.</span>
                                        </div>

                                        <!-- Volume Persistente (PVC / hostPath) -->
                                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 pt-2">
                                            <div>
                                                <label for="saas_volume_mount_path" class="block text-xs font-bold text-gray-700 mb-1">
                                                    Volume Mount Path no Container (Opcional)
                                                </label>
                                                <input type="text" id="saas_volume_mount_path" name="saas_volume_mount_path"
                                                    value="<?= htmlspecialchars($saas_tenant['volume_mount_path'] ?? '') ?>"
                                                    placeholder="Ex: /data ou /data/dude-dinovatech"
                                                    class="w-full p-2.5 text-xs font-mono border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500">
                                                <span class="text-[10px] text-gray-500">Se preenchido, monta armazenamento persistente no container. Vazio = Pod stateless (efêmero).</span>
                                            </div>
                                            <div>
                                                <label for="saas_volume_host_path" class="block text-xs font-bold text-gray-700 mb-1">
                                                    Host Path no Servidor K3s (Opcional)
                                                </label>
                                                <input type="text" id="saas_volume_host_path" name="saas_volume_host_path"
                                                    value="<?= htmlspecialchars($saas_tenant['volume_host_path'] ?? '') ?>"
                                                    placeholder="Ex: /data/dude-dinovatech (vazio = cria PVC local-path 1Gi)"
                                                    class="w-full p-2.5 text-xs font-mono border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500">
                                                <span class="text-[10px] text-gray-500">Deixe vazio para usar PVC automático (<code>local-path</code>) ou informe uma pasta do nó K3s.</span>
                                            </div>
                                        </div>

                                        <!-- Banco de Dados Isolado -->
                                        <div class="pt-3 border-t border-purple-200/60">
                                            <div class="flex items-center justify-between mb-2">
                                                <span class="text-xs font-bold text-purple-900 uppercase tracking-wider block">Conexão do Banco de Dados Dedicado (MariaDB / MySQL)</span>
                                                <span class="text-[10px] text-purple-700 bg-purple-100 px-2 py-0.5 rounded font-medium">Isolamento Multi-Tenant</span>
                                            </div>
                                            <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 mb-3">
                                                <div class="sm:col-span-8">
                                                    <label for="saas_db_host" class="block text-xs font-semibold text-gray-700 mb-1">
                                                        Host / IP do Servidor do Banco
                                                    </label>
                                                    <input type="text" id="saas_db_host" name="saas_db_host"
                                                        value="<?= htmlspecialchars($saas_tenant['db_host'] ?? (defined('SAAS_DEFAULT_DB_HOST') ? SAAS_DEFAULT_DB_HOST : (defined('DB_HOSTNAME') ? DB_HOSTNAME : '127.0.0.1'))) ?>"
                                                        placeholder="Ex: 137.131.208.19 ou db-remoto.dominio.com"
                                                        class="w-full p-2.5 text-xs font-mono border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500">
                                                    <span class="text-[10px] text-gray-500">Permite usar outro host ou VPS sem acoplamento à máquina atual.</span>
                                                </div>
                                                <div class="sm:col-span-4">
                                                    <label for="saas_db_port" class="block text-xs font-semibold text-gray-700 mb-1">
                                                        Porta
                                                    </label>
                                                    <input type="number" id="saas_db_port" name="saas_db_port"
                                                        value="<?= htmlspecialchars($saas_tenant['db_port'] ?? '3306') ?>"
                                                        placeholder="3306"
                                                        class="w-full p-2.5 text-xs font-mono border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500">
                                                </div>
                                            </div>

                                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                                <div>
                                                    <label for="saas_db_name" class="block text-xs font-semibold text-gray-700 mb-1">Nome do Banco (DB)</label>
                                                    <input type="text" id="saas_db_name" name="saas_db_name"
                                                        value="<?= htmlspecialchars($saas_tenant['db_name'] ?? '') ?>"
                                                        placeholder="Ex: dino_alfa"
                                                        class="w-full p-2.5 text-xs font-mono border border-gray-300 rounded-lg">
                                                </div>
                                                <div>
                                                    <label for="saas_db_user" class="block text-xs font-semibold text-gray-700 mb-1">Usuário do Banco</label>
                                                    <input type="text" id="saas_db_user" name="saas_db_user"
                                                        value="<?= htmlspecialchars($saas_tenant['db_user'] ?? '') ?>"
                                                        placeholder="Ex: usr_alfa"
                                                        class="w-full p-2.5 text-xs font-mono border border-gray-300 rounded-lg">
                                                </div>
                                                <div>
                                                    <label for="saas_db_password" class="block text-xs font-semibold text-gray-700 mb-1">Senha do Banco</label>
                                                    <input type="text" id="saas_db_password" name="saas_db_password"
                                                        value="<?= htmlspecialchars($saas_tenant['db_password'] ?? '') ?>"
                                                        placeholder="Senha gerada"
                                                        class="w-full p-2.5 text-xs font-mono border border-gray-300 rounded-lg">
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Variáveis de Ambiente & Módulos do Pod (Secret tenant-env) -->
                                        <div class="pt-4 border-t border-purple-200/60 space-y-3">
                                            <div class="flex items-center justify-between">
                                                <div class="flex items-center gap-1.5">
                                                    <span class="material-icons text-purple-600 text-sm">settings_suggest</span>
                                                    <span class="text-xs font-bold text-purple-900 uppercase tracking-wider">Variáveis de Ambiente & Módulos do Pod (ENVs)</span>
                                                </div>
                                                <span class="text-[10px] text-purple-700 bg-purple-100 px-2 py-0.5 rounded font-mono">Secret: tenant-env</span>
                                            </div>

                                            <div class="grid grid-cols-1 sm:grid-cols-12 gap-3">
                                                <!-- Modo Veterinário (APP_MODE_VET) -->
                                                <div class="sm:col-span-5 bg-white p-3 rounded-xl border border-purple-200/80">
                                                    <label class="block text-xs font-bold text-gray-800 mb-1 flex items-center gap-1">
                                                        <span class="material-icons text-sm text-purple-600">pets</span> Módulo Veterinário / Pet Shop
                                                    </label>
                                                    <p class="text-[11px] text-gray-500 mb-2">Define se este tenant terá fichas de pacientes, internações e banho & tosa.</p>
                                                    <div class="flex items-center gap-4">
                                                        <label class="inline-flex items-center gap-1.5 cursor-pointer text-xs font-semibold text-gray-800">
                                                            <input type="radio" name="saas_app_mode_vet" value="1" <?= (!isset($saas_tenant['app_mode_vet']) || (int)$saas_tenant['app_mode_vet'] === 1) ? 'checked' : '' ?> class="text-purple-600 focus:ring-purple-500">
                                                            <span>Ativado (Vet/Pet)</span>
                                                        </label>
                                                        <label class="inline-flex items-center gap-1.5 cursor-pointer text-xs font-semibold text-gray-800">
                                                            <input type="radio" name="saas_app_mode_vet" value="0" <?= (isset($saas_tenant['app_mode_vet']) && (int)$saas_tenant['app_mode_vet'] === 0) ? 'checked' : '' ?> class="text-purple-600 focus:ring-purple-500">
                                                            <span>Geral / Padrão</span>
                                                        </label>
                                                    </div>
                                                </div>

                                                <!-- Chave Mestra (APP_MASTER_KEY) -->
                                                <div class="sm:col-span-7 bg-white p-3 rounded-xl border border-purple-200/80">
                                                    <div class="flex items-center justify-between mb-1">
                                                        <label for="saas_app_master_key" class="block text-xs font-bold text-gray-800 flex items-center gap-1">
                                                            <span class="material-icons text-sm text-purple-600">vpn_key</span> APP_MASTER_KEY (Criptografia)
                                                        </label>
                                                        <button type="button" onclick="gerarNovaMasterKey()" class="text-[10px] font-bold text-purple-700 hover:text-purple-900 bg-purple-50 hover:bg-purple-100 px-2 py-0.5 rounded transition">
                                                            Gerar Nova Chave
                                                        </button>
                                                    </div>
                                                    <input type="text" id="saas_app_master_key" name="saas_app_master_key"
                                                        value="<?= htmlspecialchars($saas_tenant['app_master_key'] ?? '') ?>"
                                                        placeholder="Chave de 32 bytes (64 caracteres hex)"
                                                        class="w-full p-2 text-[11px] font-mono border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500">
                                                    <p class="text-[10px] text-gray-500 mt-1">Usada para criptografar tokens e credenciais deste cliente.</p>
                                                </div>
                                            </div>

                                            <!-- Variáveis Customizadas (CUSTOM_ENVS) -->
                                            <div>
                                                <label for="saas_custom_envs" class="block text-xs font-bold text-gray-800 mb-1 flex items-center justify-between">
                                                    <span class="flex items-center gap-1">
                                                        <span class="material-icons text-sm text-purple-600">tune</span> Variáveis de Ambiente Customizadas Extras
                                                    </span>
                                                    <span class="text-[10px] text-gray-400 font-mono">CHAVE=VALOR (uma por linha)</span>
                                                </label>
                                                <textarea id="saas_custom_envs" name="saas_custom_envs" rows="3"
                                                    placeholder="MODULO_FISCAL_ATIVO=true&#10;INFINITEPAY_HANDLE=clinicaalfa&#10;SMTP_FROM_NAME=Clinica Alfa"
                                                    class="w-full p-2.5 text-xs font-mono border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 bg-white leading-relaxed"><?= htmlspecialchars($saas_tenant['custom_envs'] ?? '') ?></textarea>
                                                <p class="text-[10px] text-gray-500 mt-0.5">Qualquer chave informada aqui será injetada no container do K3s para customizações avançadas do cliente.</p>
                                            </div>

                                            <!-- Rotinas Agendadas & Automação (CronJobs K3s) -->
                                            <div class="pt-3 border-t border-purple-200/60 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 bg-white/70 p-3 rounded-xl border border-purple-100">
                                                <div>
                                                    <span class="text-xs font-bold text-purple-900 uppercase tracking-wider flex items-center gap-1">
                                                        <span class="material-icons text-sm text-amber-600">schedule</span>
                                                        Rotinas Agendadas & CronJobs K3s
                                                    </span>
                                                    <span class="text-[11px] text-gray-500 block mt-0.5">
                                                        Configure e monitore scripts agendados (ex: faturamento de contratos recorrentes) na Central SaaS Master.
                                                    </span>
                                                </div>
                                                <?php if (!empty($saas_tenant['id_tenant'])): ?>
                                                    <a href="saas_tenants.php" class="inline-flex items-center gap-1 px-3 py-1.5 bg-amber-600 hover:bg-amber-700 text-white rounded-lg text-xs font-bold shadow-xs transition whitespace-nowrap">
                                                        <span class="material-icons text-xs">tune</span> Gerenciar na Central SaaS
                                                    </a>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- DADOS FISCAIS PERSONALIZADOS -->
                                <div class="border-t pt-6 mt-4">
                                    <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                                        <h3 class="text-lg font-bold text-gray-800 flex items-center">
                                            <span class="material-icons mr-2 text-amber-500">tune</span> 
                                            Personalização Fiscal (Sobreposição / Override)
                                        </h3>
                                        <span class="inline-flex items-center gap-1 text-xs font-semibold px-2.5 py-1 rounded-full bg-amber-50 text-amber-800 border border-amber-200">
                                            <span class="material-icons text-[14px]">layers</span> Precedência: Serviço &lt; Contrato
                                        </span>
                                    </div>

                                    <!-- Banner de Alerta de Sobreposição -->
                                    <div class="bg-amber-50/90 border border-amber-200 rounded-xl p-3.5 mb-5 text-xs text-amber-900 flex items-start gap-2.5 shadow-sm">
                                        <span class="material-icons text-amber-600 text-base mt-0.5">info</span>
                                        <div>
                                            <span class="font-bold">Atenção sobre a Precedência:</span> Os campos preenchidos nesta seção <strong>sobrepõem diretamente o cadastro do Serviço</strong> para todas as faturas geradas por este contrato. 
                                            <span class="block text-amber-800/90 mt-0.5">
                                                Campos deixados <em>em branco</em> continuarão herdando automaticamente as informações cadastradas no Serviço original.
                                            </span>
                                        </div>
                                    </div>

                                    <div class="mb-4">
                                        <div class="flex items-center justify-between mb-1">
                                            <label for="descricao_fiscal" class="block text-sm font-semibold text-gray-700">
                                                Descrição Fiscal da NFS-e
                                            </label>
                                            <span class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 border border-amber-300">
                                                ⚡ Sobrepõe o Serviço
                                            </span>
                                        </div>
                                        <textarea id="descricao_fiscal" name="descricao_fiscal" rows="2"
                                            class="w-full p-3 border border-amber-200 bg-amber-50/20 rounded-lg focus:outline-none focus:ring-2 focus:ring-amber-500 transition text-sm"
                                            placeholder="Ex: Mensalidade de Gestão e Suporte TI - Contrato Especial (Deixe em branco para usar o texto padrão do serviço)"><?= $contrato['descricao_fiscal'] ?? '' ?></textarea>
                                        <p class="text-[11px] text-gray-500 mt-1">Substitui a discriminação do serviço para este contrato. Suporta a variável <code class="bg-gray-100 px-1 py-0.5 rounded text-cyan-700 font-mono">{MES}</code>.</p>
                                    </div>

                                    <div class="bg-gradient-to-r from-amber-50/40 via-slate-50 to-cyan-50/40 border border-amber-200/80 rounded-xl p-4 mb-4">
                                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                            <div>
                                                <label for="select_atividade_contrato" class="block text-xs font-bold text-gray-800 mb-1 flex items-center justify-between">
                                                    <span class="flex items-center gap-1">
                                                        <span class="material-icons text-xs text-cyan-600">category</span> Atividade Municipal / Item LC 116 (ISS DF)
                                                    </span>
                                                    <span class="text-[10px] font-bold px-1.5 py-0.2 rounded bg-amber-100 text-amber-800">Sobreposição</span>
                                                </label>
                                                <select id="select_atividade_contrato" class="w-full p-2.5 border border-cyan-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-cyan-500 bg-white text-xs font-medium text-gray-800 shadow-sm">
                                                    <option value="">-- Padrão do Cadastro do Serviço --</option>
                                                    <?php foreach ($atividadesCatalog as $ativ): 
                                                        $isMatch = (($contrato['codigo_tributacao_municipio'] ?? '') == $ativ['codigo_tributacao'] || ($contrato['item_lista_servico'] ?? '') == $ativ['item_lc116']);
                                                    ?>
                                                        <option value="<?= $ativ['codigo_tributacao'] ?>" 
                                                            data-item="<?= $ativ['item_lc116'] ?>" 
                                                            data-aliquota="<?= number_format($ativ['aliquota'], 2, '.', '') ?>" 
                                                            data-cnae="<?= $ativ['cnae_sugerido'] ?>"
                                                            <?= $isMatch ? 'selected' : '' ?>>
                                                            [Cód. <?= $ativ['codigo_tributacao'] ?> | LC <?= $ativ['item_lc116'] ?>] <?= htmlspecialchars($ativ['nome_curto']) ?> (Alíq. <?= number_format($ativ['aliquota'], 2, ',', '.') ?>%)
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <p class="text-[10px] text-gray-500 mt-1">Preenche automaticamente Item LC 116, Código de Tributação, Alíquota e CNAE para este contrato.</p>
                                            </div>

                                            <div>
                                                <label for="select_cnae_contrato" class="block text-xs font-bold text-gray-800 mb-1 flex items-center justify-between">
                                                    <span class="flex items-center gap-1">
                                                        <span class="material-icons text-xs text-cyan-600">business</span> CNAE Autorizado (Ficha Cadastral)
                                                    </span>
                                                    <span class="text-[10px] font-bold px-1.5 py-0.2 rounded bg-amber-100 text-amber-800">Sobreposição</span>
                                                </label>
                                                <select id="select_cnae_contrato" class="w-full p-2.5 border border-cyan-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-cyan-500 bg-white text-xs font-medium text-gray-800 shadow-sm">
                                                    <option value="">-- Padrão do Cadastro do Serviço --</option>
                                                    <?php foreach ($cnaesCatalog as $cnae): 
                                                        $isCnaeMatch = (($contrato['codigo_cnae'] ?? '') == $cnae['codigo']);
                                                    ?>
                                                        <option value="<?= $cnae['codigo'] ?>" <?= $isCnaeMatch ? 'selected' : '' ?>>
                                                            <?= $cnae['codigo'] ?> - <?= htmlspecialchars($cnae['descricao']) ?> (<?= $cnae['tipo'] ?>)
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <p class="text-[10px] text-gray-500 mt-1">CNAE específico para as faturas deste contrato.</p>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                                        <div>
                                            <div class="flex items-center justify-between mb-1">
                                                <label for="item_lista_servico" class="block text-xs font-bold text-gray-700">
                                                    Item LC 116/03
                                                </label>
                                                <span class="text-[9px] font-semibold text-amber-700 bg-amber-50 px-1 rounded border border-amber-200">Override</span>
                                            </div>
                                            <input type="text" id="item_lista_servico" name="item_lista_servico"
                                                value="<?= $contrato['item_lista_servico'] ?? '' ?>"
                                                placeholder="Padrão Serviço (Ex: 01.05)"
                                                class="w-full p-2.5 text-sm border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-cyan-500 transition">
                                            <p class="text-[10px] text-gray-500 mt-1">Item da LC 116 para este contrato.</p>
                                        </div>

                                        <div>
                                            <div class="flex items-center justify-between mb-1">
                                                <label for="codigo_cnae" class="block text-xs font-bold text-gray-700">
                                                    Código CNAE
                                                </label>
                                                <span class="text-[9px] font-semibold text-amber-700 bg-amber-50 px-1 rounded border border-amber-200">Override</span>
                                            </div>
                                            <input type="text" id="codigo_cnae" name="codigo_cnae"
                                                value="<?= $contrato['codigo_cnae'] ?? '' ?>"
                                                placeholder="Padrão Serviço (Ex: 6202300)"
                                                class="w-full p-2.5 text-sm border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-cyan-500 transition">
                                            <p class="text-[10px] text-gray-500 mt-1">CNAE de 7 dígitos da atividade.</p>
                                        </div>

                                        <div>
                                            <div class="flex items-center justify-between mb-1">
                                                <label for="codigo_tributacao_municipio" class="block text-xs font-bold text-gray-700">
                                                    Cód. Tributação Municipal
                                                </label>
                                                <span class="text-[9px] font-semibold text-amber-700 bg-amber-50 px-1 rounded border border-amber-200">Override</span>
                                            </div>
                                            <input type="text" id="codigo_tributacao_municipio"
                                                name="codigo_tributacao_municipio"
                                                value="<?= $contrato['codigo_tributacao_municipio'] ?? '' ?>"
                                                placeholder="Padrão Serviço (Ex: 105)"
                                                class="w-full p-2.5 text-sm border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-cyan-500 transition">
                                            <p class="text-[10px] text-gray-500 mt-1">Código SEFIN DF (ex: 105).</p>
                                        </div>

                                        <div>
                                            <div class="flex items-center justify-between mb-1">
                                                <label for="codigo_nbs" class="block text-xs font-bold text-gray-700">
                                                    Código NBS
                                                </label>
                                                <span class="text-[9px] font-semibold text-amber-700 bg-amber-50 px-1 rounded border border-amber-200">Override</span>
                                            </div>
                                            <input type="text" id="codigo_nbs" name="codigo_nbs"
                                                value="<?= $contrato['codigo_nbs'] ?? '' ?>"
                                                placeholder="Padrão Serviço (Ex: 115080000)"
                                                class="w-full p-2.5 text-sm border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-cyan-500 transition">
                                            <p class="text-[10px] text-gray-500 mt-1">Nomenclatura Bras. Serviços.</p>
                                        </div>

                                        <div>
                                            <div class="flex items-center justify-between mb-1">
                                                <label for="aliquota_iss" class="block text-xs font-bold text-gray-700">
                                                    Alíquota ISS (%)
                                                </label>
                                                <span class="text-[9px] font-semibold text-amber-700 bg-amber-50 px-1 rounded border border-amber-200">Override</span>
                                            </div>
                                            <input type="number" id="aliquota_iss" name="aliquota_iss" step="0.01"
                                                min="0" max="100" value="<?= $contrato['aliquota_iss'] ?? '' ?>"
                                                placeholder="Padrão Serviço (Ex: 2.00)"
                                                class="w-full p-2.5 text-sm border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-cyan-500 transition font-semibold text-gray-800 bg-gray-50">
                                            <p class="text-[10px] text-gray-500 mt-1">Alíquota devida (ex: 2,00%).</p>
                                        </div>

                                        <div>
                                            <div class="flex items-center justify-between mb-1">
                                                <label for="iss_retido" class="block text-xs font-bold text-gray-700">
                                                    ISS Retido na Fonte?
                                                </label>
                                                <span class="text-[9px] font-semibold text-amber-700 bg-amber-50 px-1 rounded border border-amber-200">Override</span>
                                            </div>
                                            <select name="iss_retido" id="iss_retido"
                                                class="w-full p-2.5 text-sm border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-cyan-500 transition bg-white">
                                                <option value="">Padrão do Serviço</option>
                                                <option value="1" <?= ($contrato['iss_retido'] ?? '') === '1' ? 'selected' : '' ?>>Sim, Retido na Fonte</option>
                                                <option value="0" <?= ($contrato['iss_retido'] ?? '') === '0' ? 'selected' : '' ?>>Não, Normal</option>
                                            </select>
                                            <p class="text-[10px] text-gray-500 mt-1">Se o cliente deve reter o ISS.</p>
                                    </div>
                                </div>
                            </div>

                            <!-- ANOTAÇÕES TÉCNICAS E OPERACIONAIS DO CONTRATO -->
                                <div class="border-t pt-6 mt-4">
                                    <div class="flex items-center justify-between mb-2">
                                        <h3 class="text-lg font-bold text-gray-800 flex items-center">
                                            <span class="material-icons mr-2 text-cyan-600">engineering</span> 
                                            Anotações Técnicas & Operacionais do Contrato
                                        </h3>
                                        <span class="text-xs bg-cyan-50 text-cyan-700 font-semibold px-2.5 py-1 rounded-full border border-cyan-200 flex items-center gap-1">
                                            <span class="material-icons text-[14px]">edit_note</span> Editor WYSIWYG
                                        </span>
                                    </div>
                                    <p class="text-xs text-gray-500 mb-3">
                                        Registre especificações técnicas, mapas de pinagem, credenciais locais, topologia, IPs ou instruções de atendimento. Estas informações ficam disponíveis na ficha do cliente e podem ser injetadas automaticamente ao abrir agendamentos na Agenda.
                                    </p>
                                    <div class="rounded-lg overflow-hidden border border-gray-300 shadow-sm">
                                        <textarea id="descricao_personalizada" name="descricao_personalizada" rows="6"
                                            class="w-full p-3"><?= $contrato['descricao_personalizada'] ?? '' ?></textarea>
                                    </div>
                                </div>

                                <div class="pt-6 flex justify-end">
                                    <a href="contratos.php"
                                        class="px-6 py-3 mr-3 bg-gray-100 text-gray-700 font-medium rounded-lg hover:bg-gray-200 transition">Cancelar</a>
                                    <button type="submit"
                                        class="px-6 py-3 bg-cyan-600 text-white font-medium rounded-lg hover:bg-cyan-700 shadow-md transition transform hover:scale-105">
                                        <?= $is_edit ? 'Salvar Contrato' : 'Criar Contrato' ?>
                                    </button>
                                </div>
                            </div>
                        </form>
                        <div id="formMessage" class="mt-4 text-center font-medium hidden"></div>
                    </div>
                </div>

                <!-- TAB: PIX AUTOMÁTICO -->
                <?php if ($is_edit && AppHelper::isInterApiActive()): ?>
                <div id="tab-pix_automatico" class="tab-content hidden">
                    <div class="bg-white p-8 rounded-xl shadow-sm border border-gray-100 space-y-6">
                        <?php if (in_array($currentTipoCobranca, ['CORTESIA', 'TESTE'])): ?>
                            <div class="bg-amber-50 border border-amber-200 rounded-xl p-4 text-xs text-amber-900 flex items-center gap-3">
                                <span class="material-icons text-amber-600 text-xl">info</span>
                                <div>
                                    <strong>Contrato Isento de Faturamento (<?= $currentTipoCobranca === 'CORTESIA' ? 'Cortesia 🎁' : 'Teste / Trial 🧪' ?>):</strong>
                                    Este contrato não gera cobranças financeiras, logo a autorização de débito automático via Pix não é requerida.
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="flex items-center justify-between border-b pb-4">
                            <div>
                                <h3 class="text-xl font-bold text-gray-800 flex items-center gap-2">
                                    <span class="material-icons text-cyan-600">bolt</span>
                                    Débito Automático Pix (Banco Inter - Jornada 4)
                                </h3>
                                <p class="text-sm text-gray-500 mt-0.5">Gestão da autorização de débito automático recorrente vinculado a este contrato.</p>
                            </div>
                            <?php if ($pix_recorrencia): ?>
                                <?php
                                $status_badge_classes = [
                                    'APROVADA' => 'bg-green-100 text-green-800 border-green-200',
                                    'PENDENTE' => 'bg-yellow-100 text-yellow-800 border-yellow-200',
                                    'CRIADA' => 'bg-blue-100 text-blue-800 border-blue-200',
                                    'CANCELADA' => 'bg-red-100 text-red-800 border-red-200',
                                    'REJEITADA' => 'bg-gray-100 text-gray-800 border-gray-200',
                                ];
                                $badge_cls = $status_badge_classes[$pix_recorrencia['status']] ?? 'bg-gray-100 text-gray-700';
                                ?>
                                <span class="px-3 py-1 rounded-full text-xs font-bold border <?= $badge_cls ?>">
                                    <?= htmlspecialchars($pix_recorrencia['status']) ?>
                                </span>
                            <?php endif; ?>
                        </div>

                        <?php if ($pix_recorrencia): ?>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 bg-gray-50 p-4 rounded-xl border border-gray-100">
                                <div>
                                    <span class="block text-xs font-medium text-gray-500">ID da Recorrência (Banco Inter)</span>
                                    <span class="text-sm font-semibold text-gray-900 font-mono select-all"><?= htmlspecialchars($pix_recorrencia['id_rec'] ?: 'Não gerado') ?></span>
                                </div>
                                <div>
                                    <span class="block text-xs font-medium text-gray-500">Valor Recorrente Mensal</span>
                                    <span class="text-sm font-semibold text-gray-900">R$ <?= number_format((float)($pix_recorrencia['valor_recorrente'] ?: $contrato['valor_sugerido_recorrencia']), 2, ',', '.') ?></span>
                                </div>
                                <div>
                                    <span class="block text-xs font-medium text-gray-500">Data de Início das Cobranças</span>
                                    <span class="text-sm font-semibold text-gray-900"><?= !empty($pix_recorrencia['data_inicial']) ? date('d/m/Y', strtotime($pix_recorrencia['data_inicial'])) : 'N/A' ?></span>
                                </div>
                                <div>
                                    <span class="block text-xs font-medium text-gray-500">Data de Aceite pelo Cliente</span>
                                    <span class="text-sm font-semibold text-gray-900"><?= !empty($pix_recorrencia['data_aceite']) ? date('d/m/Y H:i', strtotime($pix_recorrencia['data_aceite'])) : 'Aguardando aceite' ?></span>
                                </div>
                                <?php if ($pix_recorrencia['status'] === 'CANCELADA' && !empty($pix_recorrencia['data_cancelamento'])): ?>
                                    <div>
                                        <span class="block text-xs font-medium text-gray-500">Data de Cancelamento</span>
                                        <span class="text-sm font-semibold text-red-600"><?= date('d/m/Y H:i', strtotime($pix_recorrencia['data_cancelamento'])) ?></span>
                                    </div>
                                <?php endif; ?>
                                <div>
                                    <span class="block text-xs font-medium text-gray-500">Última Sincronização com Inter</span>
                                    <span class="text-sm font-semibold text-gray-900"><?= !empty($pix_recorrencia['data_ultima_consulta']) ? date('d/m/Y H:i:s', strtotime($pix_recorrencia['data_ultima_consulta'])) : 'N/A' ?></span>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-3 pt-2">
                                <button type="button" onclick="verificarStatusPixRecorrenciaContrato('<?= htmlspecialchars($pix_recorrencia['id_rec']) ?>')" class="inline-flex items-center px-4 py-2 bg-white border border-gray-300 rounded-lg text-sm font-medium text-gray-700 hover:bg-gray-50 shadow-sm transition">
                                    <span class="material-icons text-sm mr-1.5 text-cyan-600">sync</span> Consultar Status no Banco Inter
                                </button>
                                <?php if (in_array($pix_recorrencia['status'], ['APROVADA', 'PENDENTE', 'CRIADA'])): ?>
                                    <button type="button" onclick="cancelarPixRecorrenciaContrato('<?= htmlspecialchars($pix_recorrencia['id_rec']) ?>')" class="inline-flex items-center px-4 py-2 bg-red-50 border border-red-200 rounded-lg text-sm font-medium text-red-700 hover:bg-red-100 shadow-sm transition">
                                        <span class="material-icons text-sm mr-1.5 text-red-600">block</span> Cancelar Autorização de Débito
                                    </button>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <div class="bg-blue-50 border border-blue-200 rounded-xl p-6 text-center space-y-3">
                                <div class="w-12 h-12 bg-blue-100 text-blue-600 rounded-full flex items-center justify-center mx-auto">
                                    <span class="material-icons">info</span>
                                </div>
                                <h4 class="text-base font-bold text-blue-900">Nenhum Pix Automático ativado para este contrato</h4>
                                <p class="text-sm text-blue-700 max-w-lg mx-auto">
                                    O Débito Automático via Pix (Jornada 4) é proposto ao cliente quando uma fatura é gerada. Ao escanear o QR Code de uma fatura gerada em Jornada 4 ou clicar no botão "Ativar Pix Automático" na central do cliente, a autorização é vinculada automaticamente aqui.
                                </p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- TAB 2: DOCUMENTOS (MODELOS) -->
                <div id="tab-documentos" class="tab-content hidden">
                    <div class="bg-white p-6 rounded-xl shadow-sm border border-gray-100">
                        <h3 class="text-xl font-bold text-gray-800 mb-4">Emitir Documento (Baseado em Modelo)</h3>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 items-end">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Selecione o Modelo</label>
                                <select id="select-modelo-doc"
                                    class="w-full border-gray-300 rounded p-2 border bg-white">
                                    <option value="">Carregando modelos...</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Título do Documento
                                    (Opcional)</label>
                                <input type="text" id="titulo-doc-custom"
                                    class="w-full border-gray-300 rounded p-2 border"
                                    placeholder="Ex: Contrato Personalizado">
                                <p class="text-xs text-gray-400 mt-1">Se vazio, usa o título do modelo.</p>
                            </div>
                        </div>

                        <div class="flex gap-4 mt-4">
                            <button type="button" onclick="salvarDocumento()"
                                class="bg-green-600 hover:bg-green-700 text-white font-bold py-2 px-6 rounded shadow flex items-center justify-center flex-1">
                                <span class="material-icons mr-2">save</span> Salvar no Histórico
                            </button>
                            <button type="button" onclick="gerarDocumentoModelo('print')"
                                class="bg-cyan-600 hover:bg-cyan-700 text-white font-bold py-2 px-6 rounded shadow flex items-center justify-center flex-1">
                                <span class="material-icons mr-2">print</span> Visualizar / Imprimir
                            </button>
                        </div>

                        <!-- Custom Text Editor (Hidden by default) -->
                        <div id="custom-text-container" class="mt-6 hidden">
                            <label class="block text-sm font-bold text-gray-700 mb-2">Texto Personalizado do
                                Documento</label>
                            <textarea id="editor-texto-custom" name="texto_custom"></textarea>
                        </div>

                        <!-- Variables Preview -->
                        <div id="vars-preview-container" class="mt-6 hidden">
                            <h4 class="text-sm font-bold text-gray-700 mb-2 border-b pb-1">Revisão de Campos
                                (Substituição)
                            </h4>
                            <div id="vars-grid" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
                                <!-- Inputs dynamic -->
                            </div>
                            <p class="text-xs text-gray-400 mt-2">Tecle ENTER para atualizar a visualização se
                                necessário.
                            </p>
                        </div>
                    </div>

                    <!-- HISTORY SECTION -->
                    <div class="mt-8 bg-white p-6 rounded-xl shadow-sm border border-gray-100">
                        <h3 class="text-xl font-bold text-gray-800 mb-4">Histórico de Documentos Emitidos</h3>
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th
                                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                            Título</th>
                                        <th
                                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                            Tipo</th>
                                        <th
                                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                            Emissor</th>
                                        <th
                                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                            Data</th>
                                        <th
                                            class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">
                                            Ações</th>
                                    </tr>
                                </thead>
                                <tbody id="lista-docs-emitidos" class="bg-white divide-y divide-gray-200">
                                    <tr>
                                        <td colspan="5" class="px-6 py-4 text-center text-gray-500">Carregando...</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

            </div>

        </main>
    </div>

    <?php include 'components/layout_scripts.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script>
        const ID_RECORRENCIA = '<?= $id_recorrencia ?>';
        const BASE_URL = 'app.php'; // Relative to root since we are in root

        $(document).ready(function () {
            $('.select2-enable').select2({
                width: '100%',
                placeholder: 'Selecione...'
            });
            $('#id_servico').on('select2:select', function (e) { updateValorSugerido(); });

            updateValorSugerido(); // Init

            // Init Tabs
            if (ID_RECORRENCIA) {
                carregarModelosDoc();
                carregarHistoricoDocs();
            }

            // Init TinyMCE para Documentos
            tinymce.init({
                selector: '#editor-texto-custom',
                height: 300,
                menubar: true, // Enable menubar
                plugins: [
                    'advlist', 'autolink', 'lists', 'link', 'image', 'charmap', 'preview',
                    'anchor', 'searchreplace', 'visualblocks', 'code', 'fullscreen',
                    'insertdatetime', 'media', 'table', 'help', 'wordcount'
                ],
                toolbar: 'undo redo | blocks fontfamily fontsize | ' +
                    'bold italic backcolor forecolor | lineheight | alignleft aligncenter ' +
                    'alignright alignjustify | bullist numlist outdent indent | ' +
                    'table hr | code removeformat | help',
                content_style: 'body { font-family:Helvetica,Arial,sans-serif; font-size:14px }',
                font_size_formats: '8pt 10pt 12pt 14pt 16pt 18pt 24pt 36pt 48pt',
            });

            // Init TinyMCE para Anotações Técnicas do Contrato
            tinymce.init({
                selector: '#descricao_personalizada',
                height: 260,
                menubar: 'edit insert view format table tools',
                plugins: [
                    'advlist', 'autolink', 'lists', 'link', 'table', 'code', 'searchreplace', 'visualblocks', 'wordcount'
                ],
                toolbar: 'undo redo | fontfamily fontsize | bold italic underline forecolor backcolor | ' +
                    'bullist numlist | table | code removeformat',
                content_style: 'body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; font-size: 13px; line-height: 1.5; color: #1e293b; } table { border-collapse: collapse; width: 100%; } th, td { border: 1px solid #cbd5e1; padding: 6px 8px; } th { background-color: #f1f5f9; font-weight: 600; }',
                font_size_formats: '9pt 10pt 11pt 12pt 14pt 16pt',
                branding: false,
                statusbar: true
            });
        });

        // Tabs Logic
        function openTab(tabName) {
            // Oculta todas as abas
            $('#tab-dados, #tab-documentos, #tab-pix_automatico').addClass('hidden');
            $('.tab-btn').removeClass('active');

            // Exibe a aba clicada
            $('#tab-' + tabName).removeClass('hidden');
            $('.tab-btn[onclick*="' + tabName + '"]').addClass('active');

            // Ao entrar na aba de documentos, carrega dados e histórico
            if (tabName === 'documentos' && ID_RECORRENCIA) {
                carregarModelosDoc();
                carregarHistoricoDocs();
            }
        }

        // --- DOCUMENTOS MODELOS ---
        function carregarModelosDoc() {
            $.post(BASE_URL, { action: 'get_modelos_documentos' }, function (res) {
                if (res.success) {
                    let html = '<option value="">Selecione um modelo...</option>';
                    res.data.forEach(m => {
                        html += `<option value="${m.id_modelo}">${m.titulo} (${m.tipo})</option>`;
                    });
                    $('#select-modelo-doc').html(html);
                }
            }, 'json');

            // Listen for change
            $('#select-modelo-doc').change(function () {
                let idModelo = $(this).val();
                $('#vars-preview-container').addClass('hidden');
                $('#custom-text-container').addClass('hidden');

                if (!idModelo) return;

                // Fetch vars (Adapt for Recorrencia)
                $.post(BASE_URL, { action: 'get_modelo_vars_preview', id_modelo: idModelo, id_recorrencia: ID_RECORRENCIA }, function (res) {
                    res = typeof res === 'string' ? JSON.parse(res) : res;

                    if (res.has_custom_text) {
                        $('#custom-text-container').removeClass('hidden');
                        tinymce.get('editor-texto-custom').setContent('');
                    }

                    if (res.vars && res.success) {
                        // Removed preview logic for brevity unless needed, 
                        // but keeping structure if we want to show preview of fields like CLIENT, SERVICE etc.
                        // For now, simple implementation
                    }
                }, 'json');
            });
        }

        function salvarDocumento() {
            let idModelo = $('#select-modelo-doc').val();
            if (!idModelo) { alert('Selecione um modelo.'); return; }
            if (!ID_RECORRENCIA) { alert('Salve o contrato antes.'); return; }

            let tituloCustom = $('#titulo-doc-custom').val();
            let customContent = '';
            if (!$('#custom-text-container').hasClass('hidden')) {
                customContent = tinymce.get('editor-texto-custom').getContent();
            }

            // Collect overrides
            let overrides = {};
            if (customContent) overrides['{{TEXTO_PERSONALIZADO}}'] = customContent;

            $.post(BASE_URL, {
                action: 'save_document_emitted',
                id_recorrencia: ID_RECORRENCIA, // Changed from id_atendimento
                id_modelo: idModelo,
                titulo_custom: tituloCustom,
                overrides: overrides
            }, function (res) {
                try { res = typeof res === 'string' ? JSON.parse(res) : res; } catch (e) { }

                if (res.success) {
                    carregarHistoricoDocs();
                    // Show success feedback
                    alert('Documento salvo no histórico!');
                } else {
                    alert('Erro ao salvar: ' + (res.message || 'Desconhecido'));
                }
            });
        }

        function gerarDocumentoModelo(mode) {
            let idModelo = $('#select-modelo-doc').val();
            if (!idModelo) { alert('Selecione um modelo.'); return; }
            if (!ID_RECORRENCIA) { alert('Salve o contrato antes.'); return; }

            // Create form
            let form = document.createElement('form');
            form.method = 'POST';
            form.action = 'modules/Vet/documento_print.php'; // Path to printer
            form.target = '_blank';

            let inputId = document.createElement('input');
            inputId.type = 'hidden';
            inputId.name = 'id_recorrencia';
            inputId.value = ID_RECORRENCIA;
            form.appendChild(inputId);

            let inputMod = document.createElement('input');
            inputMod.type = 'hidden';
            inputMod.name = 'id_modelo';
            inputMod.value = idModelo;
            form.appendChild(inputMod);

            let tituloCustom = $('#titulo-doc-custom').val();
            if (tituloCustom) {
                let inputT = document.createElement('input');
                inputT.type = 'hidden';
                inputT.name = 'titulo_custom';
                inputT.value = tituloCustom;
                form.appendChild(inputT);
            }

            if (!$('#custom-text-container').hasClass('hidden')) {
                let customContent = tinymce.get('editor-texto-custom').getContent();
                let inputCustom = document.createElement('input');
                inputCustom.type = 'hidden';
                inputCustom.name = 'overrides[{{TEXTO_PERSONALIZADO}}]';
                inputCustom.value = customContent;
                form.appendChild(inputCustom);
            }

            document.body.appendChild(form);
            form.submit();
            document.body.removeChild(form);
        }

        function carregarHistoricoDocs() {
            if (!ID_RECORRENCIA) return;
            $.post(BASE_URL, { action: 'get_documentos_emitidos', id_recorrencia: ID_RECORRENCIA }, function (res) {
                if (res.success) {
                    let html = '';
                    if (res.data.length === 0) {
                        html = '<tr><td colspan="5" class="px-6 py-4 text-center text-gray-500">Nenhum documento emitido.</td></tr>';
                    } else {
                        res.data.forEach(d => {
                            let dataF = new Date(d.data_emissao).toLocaleString('pt-BR');
                            html += `
                                 <tr>
                                     <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">${d.titulo || d.tipo}</td>
                                     <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">${d.tipo}</td>
                                     <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">${d.nome_emissor || '-'}</td>
                                     <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">${dataF}</td>
                                     <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                         <a href="#" class="text-indigo-600 hover:text-indigo-900 mr-3" 
                                            onclick="verDocumentoSalvo(${d.id_documento_emitido}); return false;"><span class="material-icons text-sm" style="vertical-align: middle;">visibility</span> Ver</a>
                                         <a href="#" class="text-red-600 hover:text-red-900" 
                                            onclick="excluirDocumento(${d.id_documento_emitido}); return false;"><span class="material-icons text-sm" style="vertical-align: middle;">delete</span> Excluir</a>
                                     </td>
                                 </tr>
                             `;
                        });
                    }
                    $('#lista-docs-emitidos').html(html);
                } else {
                    $('#lista-docs-emitidos').html('<tr><td colspan="5" class="px-6 py-4 text-center text-red-500">Erro ao carregar.</td></tr>');
                }
            }, 'json');
        }

        function verDocumentoSalvo(id) {
            window.open('modules/Vet/documento_view.php?id=' + id, '_blank'); // Adjust path
        }

        function excluirDocumento(id) {
            if (!confirm('Tem certeza que deseja excluir?')) return;
            $.post(BASE_URL, { action: 'excluir_documento_emitido', id_documento: id }, function (res) {
                if (res.success) carregarHistoricoDocs();
                else alert('Erro: ' + (res.message || 'Desconhecido'));
            }, 'json');
        }

        function updateValorSugerido() {
            const select = document.getElementById('id_servico');
            const valorInput = document.getElementById('valor_sugerido_recorrencia');
            const selectedOption = select.options[select.selectedIndex];
            const valor = selectedOption.getAttribute('data-valor');
            const tipoCobranca = $('input[name="tipo_cobranca"]:checked').val() || 'COMERCIAL';

            if (tipoCobranca === 'CORTESIA') {
                if (!valorInput.value) valorInput.value = '0.00';
            } else if (valor && !valorInput.value) { // Update only if empty
                valorInput.value = valor;
            }
        }

        function adicionarDiasFim(dias) {
            let dataBase = $('#data_inicio_cobranca').val();
            let d = dataBase ? new Date(dataBase + 'T12:00:00') : new Date();
            d.setDate(d.getDate() + dias);
            let y = d.getFullYear();
            let m = String(d.getMonth() + 1).padStart(2, '0');
            let dia = String(d.getDate()).padStart(2, '0');
            $('#data_fim_cobranca').val(`${y}-${m}-${dia}`);
        }

        function atualizarModalidadeCobranca(tipo) {
            // Remove destaque ativo de todos os cards
            $('#card-modalidade-comercial').removeClass('border-cyan-500 ring-2 ring-cyan-200 bg-cyan-50/20').addClass('border-gray-200');
            $('#card-modalidade-cortesia').removeClass('border-emerald-500 ring-2 ring-emerald-200 bg-emerald-50/20').addClass('border-gray-200');
            $('#card-modalidade-teste').removeClass('border-amber-500 ring-2 ring-amber-200 bg-amber-50/20').addClass('border-gray-200');

            const badge = $('#badge-tipo-cobranca');
            const containerMotivo = $('#container-motivo-cortesia');
            const alerta = $('#alerta-isencao-faturamento');
            const textoExplicacao = $('#texto-explicacao-isencao');
            const valorInput = $('#valor_sugerido_recorrencia');
            const atalhosTeste = $('#atalhos-dias-teste');
            const avisoVenc = $('#aviso-vencimento-cortesia');
            const dicaValor = $('#dica-valor-cortesia');

            if (tipo === 'CORTESIA') {
                $('#card-modalidade-cortesia').addClass('border-emerald-500 ring-2 ring-emerald-200 bg-emerald-50/20').removeClass('border-gray-200');
                badge.attr('class', 'self-start sm:self-auto px-2.5 py-1 text-xs font-bold rounded-full bg-emerald-100 text-emerald-800 border border-emerald-300').text('🎁 Cortesia (Isento)');
                containerMotivo.removeClass('hidden');
                alerta.attr('class', 'p-3 rounded-lg text-xs flex items-start gap-2 mb-3 bg-emerald-50 border border-emerald-200 text-emerald-900');
                textoExplicacao.html('<strong>Cortesia 100% Isenta:</strong> O sistema <strong>NÃO gerará faturas</strong> nem débitos automáticos no Pix para este cliente. Caso haja Pod SaaS K3s vinculado, ele funcionará normalmente sem interrupção financeira.');
                atalhosTeste.addClass('hidden');
                avisoVenc.text('Vencimento dispensado (não gera fatura financeira).');
                dicaValor.text('Valor 0,00 ou valor de tabela referencial da cortesia.');
                if (!valorInput.val() || valorInput.val() === '') {
                    valorInput.val('0.00');
                }
            } else if (tipo === 'TESTE') {
                $('#card-modalidade-teste').addClass('border-amber-500 ring-2 ring-amber-200 bg-amber-50/20').removeClass('border-gray-200');
                badge.attr('class', 'self-start sm:self-auto px-2.5 py-1 text-xs font-bold rounded-full bg-amber-100 text-amber-800 border border-amber-300').text('🧪 Teste / Trial');
                containerMotivo.removeClass('hidden');
                alerta.attr('class', 'p-3 rounded-lg text-xs flex items-start gap-2 mb-3 bg-amber-50 border border-amber-200 text-amber-900');
                textoExplicacao.html('<strong>Período de Demonstração / Teste (Trial):</strong> Nenhuma fatura será gerada durante o período de avaliação do SaaS. Recomendamos definir a <strong>Data Fim</strong> abaixo para controlar o prazo concedido ao cliente.');
                atalhosTeste.removeClass('hidden');
                avisoVenc.text('Não aplicável durante o período de testes.');
                dicaValor.text('Valor 0,00 ou valor previsto que passará a ser cobrado após o teste.');
                if (!valorInput.val() || valorInput.val() === '') {
                    valorInput.val('0.00');
                }
            } else {
                $('#card-modalidade-comercial').addClass('border-cyan-500 ring-2 ring-cyan-200 bg-cyan-50/20').removeClass('border-gray-200');
                badge.attr('class', 'self-start sm:self-auto px-2.5 py-1 text-xs font-bold rounded-full bg-cyan-100 text-cyan-800 border border-cyan-200').text('💳 Comercial');
                containerMotivo.addClass('hidden');
                atalhosTeste.addClass('hidden');
                avisoVenc.text('Dia do mês em que a fatura vencerá (1 a 31).');
                dicaValor.text('Valor monetário faturado e cobrado a cada período.');
                if (valorInput.val() === '0.00' || valorInput.val() === '0') {
                    updateValorSugerido();
                }
            }
        }

        // Auto-preenchimento ao selecionar Atividade Municipal no Contrato
        $('#select_atividade_contrato').on('change', function() {
            const opt = $(this).find('option:selected');
            if (!opt.val()) return;

            const item = opt.data('item');
            const aliquota = opt.data('aliquota');
            const cnae = opt.data('cnae');
            const codTrib = opt.val();

            if (item) $('#item_lista_servico').val(item);
            if (codTrib) $('#codigo_tributacao_municipio').val(codTrib);
            if (aliquota !== undefined) $('#aliquota_iss').val(aliquota);
            if (cnae) {
                $('#codigo_cnae').val(cnae);
                $('#select_cnae_contrato').val(cnae);
            }
        });

        // Sincronização ao selecionar CNAE no Contrato
        $('#select_cnae_contrato').on('change', function() {
            const cnaeVal = $(this).val();
            if (cnaeVal) {
                $('#codigo_cnae').val(cnaeVal);
            }
        });

        // Keep existing save Logic
        $('#contratoForm').on('submit', function (e) {
            e.preventDefault();

            // Sincroniza instâncias do TinyMCE para os textareas antes de serializar
            if (typeof tinymce !== 'undefined') {
                tinymce.triggerSave();
            }

            const btn = $(this).find('button[type="submit"]');
            const originalText = btn.text();
            btn.prop('disabled', true).text('Processando...');

            $.ajax({
                url: 'app.php',
                type: 'POST',
                data: $(this).serialize(),
                dataType: 'json',
                success: function (response) {
                    const msgDiv = $('#formMessage');
                    msgDiv.removeClass('hidden text-green-600 text-red-600');
                    msgDiv.text(response.message);

                    if (response.success) {
                        msgDiv.addClass('text-green-600');
                        setTimeout(() => {
                            window.location.href = 'contratos.php';
                        }, 1500);
                    } else {
                        msgDiv.addClass('text-red-600');
                        btn.prop('disabled', false).text(originalText);
                    }
                    msgDiv.show();
                },
                error: function () {
                    alert('Erro de conexão.');
                    btn.prop('disabled', false).text(originalText);
                }
            });
        });

        function verificarStatusPixRecorrenciaContrato(idRec) {
            if (!idRec) {
                alert('ID da recorrência não disponível.');
                return;
            }
            const btn = event.currentTarget;
            const originalHtml = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<span class="material-icons text-sm mr-1.5 animate-spin">sync</span> Consultando...';

            $.post('../inter/endpoint.php?action=consultar_status_recorrencia', { idRec: idRec }, function(res) {
                btn.disabled = false;
                btn.innerHTML = originalHtml;
                if (res.success) {
                    alert('Status da Recorrência atualizado: ' + (res.status || 'OK'));
                    window.location.reload();
                } else {
                    alert('Erro ao consultar: ' + (res.message || 'Falha na comunicação'));
                }
            }, 'json').fail(function() {
                btn.disabled = false;
                btn.innerHTML = originalHtml;
                alert('Erro de conexão com o servidor.');
            });
        }

        function cancelarPixRecorrenciaContrato(idRec) {
            if (!idRec) {
                alert('ID da recorrência não disponível.');
                return;
            }
            if (!confirm('Atenção: Deseja realmente cancelar a autorização de Pix Automático deste contrato no Banco Inter?\n\nEsta ação cancelará os futuros débitos automáticos mensais.')) {
                return;
            }

            const btn = event.currentTarget;
            const originalHtml = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<span class="material-icons text-sm mr-1.5 animate-spin">hourglass_top</span> Cancelando...';

            $.post('../inter/endpoint.php?action=cancelar_pix_recorrencia_contrato', { idRec: idRec }, function(res) {
                btn.disabled = false;
                btn.innerHTML = originalHtml;
                if (res.success) {
                    alert('Pix Automático do contrato cancelado com sucesso no Banco Inter.');
                    window.location.reload();
                } else {
                    alert('Erro ao cancelar: ' + (res.message || 'Erro no banco'));
                }
            }, 'json').fail(function() {
                btn.disabled = false;
                btn.innerHTML = originalHtml;
                alert('Erro de conexão ao cancelar recorrência.');
            });
        }

        function verificarServicoSaas() {
            const opt = $('#id_servico').find('option:selected');
            const tipo = opt.data('tipo');
            if (tipo === 'SAAS_INSTANCE') {
                $('#secao_saas_container').removeClass('hidden');
                if (!$('#saas_slug_instancia').val()) {
                    gerarSlugDoCliente();
                }
                if (opt.data('image') && !$('#saas_versao_imagem').val()) $('#saas_versao_imagem').val(opt.data('image'));
                if (opt.data('readiness') && !$('#saas_readiness_path').val()) $('#saas_readiness_path').val(opt.data('readiness'));
                if (opt.data('memory') && !$('#saas_limite_memoria').val()) $('#saas_limite_memoria').val(opt.data('memory'));
                if (opt.data('cpu') && !$('#saas_limite_cpu').val()) $('#saas_limite_cpu').val(opt.data('cpu'));
            } else {
                if (!$('#saas_slug_instancia').val()) {
                    $('#secao_saas_container').addClass('hidden');
                }
            }
        }

        function atualizarSugestoesSaaS(slug) {
            slug = slug.toLowerCase().replace(/[^a-z0-9-]/g, '');
            $('#saas_slug_instancia').val(slug);
            $('#preview_ns').text('tenant-' + (slug || 'slug'));
            if (!$('#saas_subdominio').val() || $('#saas_subdominio').val().endsWith('.dinovatech.com.br')) {
                $('#saas_subdominio').val((slug ? slug : 'cliente') + '.dinovatech.com.br');
            }
            if (!$('#saas_db_name').val() || $('#saas_db_name').val().startsWith('dino_')) {
                $('#saas_db_name').val('dino_' + slug.replace(/-/g, '_'));
            }
            if (!$('#saas_db_user').val() || $('#saas_db_user').val().startsWith('usr_')) {
                $('#saas_db_user').val('usr_' + slug.replace(/-/g, '_'));
            }
        }

        function gerarSlugDoCliente() {
            const nomeCliente = $('#id_cliente').find('option:selected').text().trim();
            if (!nomeCliente || nomeCliente.includes('Selecione')) {
                return;
            }
            let slug = nomeCliente.normalize('NFD').replace(/[\u0300-\u036f]/g, "")
                                  .toLowerCase().replace(/[^a-z0-9]+/g, '-')
                                  .replace(/^-+|-+$/g, '');
            if (slug.length > 30) slug = slug.substring(0, 30).replace(/-$/, '');
            atualizarSugestoesSaaS(slug);

            if (!$('#saas_db_password').val()) {
                const chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
                let pass = '';
                for (let i = 0; i < 16; i++) pass += chars.charAt(Math.floor(Math.random() * chars.length));
                $('#saas_db_password').val(pass);
            }

            if (!$('#saas_app_master_key').val()) {
                gerarNovaMasterKey();
            }
        }

        function gerarNovaMasterKey() {
            const hex = '0123456789abcdef';
            let key = '';
            for (let i = 0; i < 64; i++) key += hex.charAt(Math.floor(Math.random() * hex.length));
            $('#saas_app_master_key').val(key);
        }

        function dispararProvisionamentoPod(idTenant) {
            if (!confirm('Deseja provisionar/atualizar o Pod desta instância no Cluster K3s agora?')) return;
            const btn = $('#btnProvisionarPod');
            const orig = btn.html();
            btn.prop('disabled', true).html('<span class="material-icons text-xs animate-spin">sync</span> Provisionando...');

            $.post('app.php', { action: 'saas_provision_pod', id_tenant: idTenant }, function(res) {
                btn.prop('disabled', false).html(orig);
                if (res.success) {
                    alert('Sucesso: ' + res.message);
                    window.location.reload();
                } else {
                    alert('Erro no provisionamento: ' + res.message);
                }
            }, 'json').fail(function() {
                btn.prop('disabled', false).html(orig);
                alert('Erro de comunicação com o servidor ao provisionar Pod.');
            });
        }

        function alterarEscalaPod(idTenant, replicas) {
            const acao = (replicas === 0) ? 'suspender' : 'reativar';
            if (!confirm(`Deseja realmente ${acao} o Pod desta instância no Cluster K3s?`)) return;

            $.post('app.php', { action: 'saas_scale_pod', id_tenant: idTenant, replicas: replicas }, function(res) {
                if (res.success) {
                    alert(res.message);
                    window.location.reload();
                } else {
                    alert('Erro: ' + res.message);
                }
            }, 'json').fail(function() {
                alert('Falha de conexão ao alterar estado do pod.');
            });
        }

        $(document).ready(function() {
            verificarServicoSaas();
            const tipoInicial = $('input[name="tipo_cobranca"]:checked').val() || 'COMERCIAL';
            atualizarModalidadeCobranca(tipoInicial);
        });
    </script>
</body>

</html>