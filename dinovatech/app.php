<?php
// app.php
session_set_cookie_params(0, '/');
session_start();

include "../database.php"; // Seu arquivo com DBConnect, DBExecute, etc.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/helpers/AppHelper.php';
require_once __DIR__ . '/helpers/FiscalCatalogHelper.php';
require_once __DIR__ . '/helpers/EncryptionHelper.php';
require_once __DIR__ . '/helpers/ContaDevHelper.php';
require_once __DIR__ . '/helpers/StorageMigrationHelper.php';
require_once __DIR__ . '/modules/Fiscal/bootstrap.php';

// ACTION GET: Toggle Status Cliente (Direct Link)
if (isset($_GET['action']) && $_GET['action'] === 'toggle_status_cliente') {
    $link = DBConnect();
    $id = mysqli_real_escape_string($link, $_GET['id'] ?? '');
    $status = (int) ($_GET['status'] ?? 1);

    if ($id) {
        $query = "UPDATE Clientes SET ativo = $status WHERE id_cliente = '$id'";
        DBExecute($link, $query);
    }
    DBClose($link);

    header("Location: clientes.php");
    exit();
}

// ACTION GET/POST: Download Backup BD
if ((isset($_GET['action']) && $_GET['action'] === 'download_backup') || (isset($_POST['action']) && $_POST['action'] === 'download_backup')) {
    $file = null;
    $filename = null;
    $contentType = 'application/octet-stream';

    // Recupera o Nome Fantasia da empresa para compor o nome do arquivo
    $empresaNome = AppHelper::getCompanyName();
    if (function_exists('iconv')) {
        $empresaNomeClean = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $empresaNome) ?: $empresaNome;
    } else {
        $empresaNomeClean = $empresaNome;
    }
    $slugEmpresa = preg_replace('/[^a-zA-Z0-9_\-]+/', '_', trim($empresaNomeClean));
    $slugEmpresa = trim($slugEmpresa, '_');
    $sufixoEmpresa = !empty($slugEmpresa) ? '_' . $slugEmpresa : '';

    if (file_exists('../backup_bd.zip')) {
        $file = '../backup_bd.zip';
        $filename = 'backup_bd' . $sufixoEmpresa . '_' . date('Y-m-d_H-i-s') . '.zip';
        $contentType = 'application/zip';
    } elseif (file_exists('../backup_bd.sql.gz')) {
        $file = '../backup_bd.sql.gz';
        $filename = 'backup_bd' . $sufixoEmpresa . '_' . date('Y-m-d_H-i-s') . '.sql.gz';
        $contentType = 'application/x-gzip';
    } elseif (file_exists('../backup_bd.sql')) {
        $file = '../backup_bd.sql';
        $filename = 'backup_bd' . $sufixoEmpresa . '_' . date('Y-m-d_H-i-s') . '.sql';
        $contentType = 'application/sql';
    } elseif (file_exists('../estrutura.sql') && file_exists('../dados.sql')) {
        $file = '../estrutura.sql';
        $filename = 'backup_bd' . $sufixoEmpresa . '_' . date('Y-m-d_H-i-s') . '.sql';
        $contentType = 'application/sql';
    }

    if ($file && file_exists($file)) {
        if (ob_get_level()) {
            ob_end_clean();
        }
        header('Content-Description: File Transfer');
        header('Content-Type: ' . $contentType);
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Expires: 0');
        header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
        header('Pragma: public');
        header('Content-Length: ' . filesize($file));
        readfile($file);
        exit();
    } else {
        header('Content-Type: text/plain');
        echo "Arquivo de backup nao encontrado.";
        exit();
    }
}

header('Content-Type: application/json'); // Sempre retorna JSON

$link = DBConnect(); // Abre a conexão UMA VEZ para toda a requisição AJAX

// Verifica se a conexão falhou
if (!$link) {
    echo json_encode(['success' => false, 'message' => 'Erro de conexão com o banco de dados.']);
    exit(); // Sai do script se não houver conexão
}

error_reporting(E_ALL);
ini_set('display_errors', 1);

$response = ['success' => false, 'message' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST' || $_SERVER['REQUEST_METHOD'] === 'GET') {
    $action = $_POST['action'] ?? $_GET['action'] ?? $_REQUEST['action'] ?? '';

    switch ($action) {
        // ACTIONS: Catálogo e Referência Fiscal Nacional (TribRef...)
        case 'search_fiscal_catalog':
            $termo = trim($_POST['termo'] ?? $_GET['termo'] ?? '');
            $tipo = trim($_POST['tipo'] ?? $_GET['tipo'] ?? 'tributacao');
            
            if ($tipo === 'nbs') {
                $results = FiscalCatalogHelper::searchNbs($termo, $link);
            } else {
                $results = FiscalCatalogHelper::searchTributacaoNacional($termo, $link);
            }
            $response['success'] = true;
            $response['data'] = $results;
            break;

        case 'get_correlacao_reforma':
            $cTribNac = trim($_POST['codigo_trib_nac'] ?? '');
            $cNbs = trim($_POST['codigo_nbs'] ?? '');
            $correlacao = FiscalCatalogHelper::getCorrelacaoReforma($cTribNac, $cNbs, $link);
            $nbsDisponiveis = FiscalCatalogHelper::getNbsDisponiveisPorTribNac($cTribNac, $link);
            $validacao = FiscalCatalogHelper::validarCorrelacao(
                $cTribNac, 
                $cNbs ?: ($correlacao['codigo_nbs'] ?? null), 
                $correlacao['classificacao_trib_ibs_cbs'] ?? null, 
                $correlacao['indicador_operacao'] ?? null, 
                $correlacao['cst_ibs_cbs'] ?? null, 
                $link
            );
            $response['success'] = true;
            $response['data'] = $correlacao;
            $response['nbs_disponiveis'] = $nbsDisponiveis;
            $response['validacao'] = $validacao;
            break;

        case 'validar_correlacao_fiscal':
            $cTribNac = trim($_POST['codigo_trib_nac'] ?? '');
            $cNbs = trim($_POST['codigo_nbs'] ?? '');
            $cClassTrib = trim($_POST['classificacao_trib_ibs_cbs'] ?? '');
            $cIndOp = trim($_POST['indicador_operacao'] ?? '');
            $cst = trim($_POST['cst_ibs_cbs'] ?? '');
            $validacao = FiscalCatalogHelper::validarCorrelacao($cTribNac, $cNbs, $cClassTrib, $cIndOp, $cst, $link);
            $response['success'] = $validacao['valido'];
            $response['message'] = $validacao['mensagem'];
            $response['data'] = $validacao;
            break;

        // ACTIONS: ContaDev Integration
        case 'contadev_login':
            $email = trim($_POST['email'] ?? '');
            $password = trim($_POST['password'] ?? '');
            $res = ContaDevHelper::login($link, $email, $password);
            $response = array_merge($response, $res);
            break;

        case 'contadev_status':
            $res = ContaDevHelper::getAccountStatus($link);
            $response['success'] = true;
            $response['data'] = $res;
            break;

        case 'contadev_disconnect':
            $res = ContaDevHelper::disconnect($link);
            $response = array_merge($response, $res);
            break;

        case 'contadev_import_fatura':
            $idFatura = $_POST['id_fatura'] ?? null;
            $force = !empty($_POST['force']);
            if (!$idFatura) {
                $response['message'] = "ID da fatura não fornecido.";
                break;
            }
            $res = ContaDevHelper::importInvoice($link, $idFatura, $force);
            $response = array_merge($response, $res);
            break;

        case 'contadev_check_fatura':
            $idFatura = $_POST['id_fatura'] ?? $_GET['id_fatura'] ?? null;
            if (!$idFatura) {
                $response['message'] = "ID da fatura não fornecido.";
                break;
            }
            $statusAcc = ContaDevHelper::getAccountStatus($link);
            if (!$statusAcc['active']) {
                $response['success'] = true;
                $response['data'] = ['already_imported' => false, 'active' => false];
                break;
            }
            $config = ContaDevHelper::getConfig($link);
            $token = EncryptionHelper::decrypt($config['contadev_token'] ?? '');
            $cnpjId = $config['contadev_cnpj_id'] ?? '';
            $res = ContaDevHelper::checkInvoiceAlreadyImported($link, $idFatura, $token, $cnpjId);
            $response['success'] = true;
            $response['data'] = $res;
            break;

        // NOVA ACTION: Registrar Vacina
        case 'register_vaccine':
            if (!AppHelper::isVetMode()) {
                $response['message'] = "Modo Veterinário desativado.";
                break;
            }
            $id_pet = $_POST['id_pet'] ?? '';
            $id_vacina = $_POST['id_vacina'] ?? '';
            $data_aplicacao = $_POST['data_aplicacao'] ?? date('Y-m-d');
            $data_proxima = $_POST['data_proxima'] ?? NULL;
            $lote = $_POST['lote'] ?? '';
            $observacoes = $_POST['observacoes'] ?? '';

            if (empty($id_pet) || empty($id_vacina) || empty($data_aplicacao)) {
                $response['message'] = "Pet, Vacina e Data de Aplicação são obrigatórios.";
            } else {
                $id_pet = (int) $id_pet;
                $id_vacina = (int) $id_vacina;
                $data_aplicacao = mysqli_real_escape_string($link, $data_aplicacao);
                $data_proxima_val = $data_proxima ? "'" . mysqli_real_escape_string($link, $data_proxima) . "'" : "NULL";
                $lote = mysqli_real_escape_string($link, $lote);
                $observacoes = mysqli_real_escape_string($link, $observacoes);

                $query = "INSERT INTO CarteiraVacinas (id_pet, id_vacina, data_aplicacao, data_vencimento, lote, observacao) 
                          VALUES ($id_pet, $id_vacina, '$data_aplicacao', $data_proxima_val, '$lote', '$observacoes')";

                if (DBExecute($link, $query)) {
                    $response['success'] = true;
                    $response['message'] = "Vacina registrada com sucesso!";
                } else {
                    $response['message'] = "Erro ao registrar vacina: " . mysqli_error($link);
                }
            }
            break;

        case 'edit_vaccine':
            if (!AppHelper::isVetMode()) {
                $response['message'] = "Modo Veterinário desativado.";
                break;
            }
            $id_carteira = $_POST['id_carteira'] ?? '';
            $id_vacina = $_POST['id_vacina'] ?? '';
            $data_aplicacao = $_POST['data_aplicacao'] ?? '';
            $data_proxima = $_POST['data_proxima'] ?? NULL;
            $lote = $_POST['lote'] ?? '';
            $observacoes = $_POST['observacoes'] ?? '';

            if (empty($id_carteira) || empty($id_vacina) || empty($data_aplicacao)) {
                $response['message'] = "ID da aplicação, Vacina e Data de Aplicação são obrigatórios.";
            } else {
                $id_carteira = (int) $id_carteira;
                $id_vacina = (int) $id_vacina;
                $data_aplicacao = mysqli_real_escape_string($link, $data_aplicacao);
                $data_proxima_val = $data_proxima ? "'" . mysqli_real_escape_string($link, $data_proxima) . "'" : "NULL";
                $lote = mysqli_real_escape_string($link, $lote);
                $observacoes = mysqli_real_escape_string($link, $observacoes);

                $query = "UPDATE CarteiraVacinas SET 
                            id_vacina = $id_vacina, 
                            data_aplicacao = '$data_aplicacao', 
                            data_vencimento = $data_proxima_val, 
                            lote = '$lote', 
                            observacao = '$observacoes' 
                          WHERE id_carteira = $id_carteira";

                if (DBExecute($link, $query)) {
                    $response['success'] = true;
                    $response['message'] = "Vacina atualizada com sucesso!";
                } else {
                    $response['message'] = "Erro ao atualizar vacina: " . mysqli_error($link);
                }
            }
            break;

        case 'delete_vaccine':
            if (!AppHelper::isVetMode()) {
                $response['message'] = "Modo Veterinário desativado.";
                break;
            }
            $id_carteira = $_POST['id_carteira'] ?? '';

            if (empty($id_carteira)) {
                $response['message'] = "ID da aplicação é obrigatório.";
            } else {
                $id_carteira = (int) $id_carteira;
                $query = "DELETE FROM CarteiraVacinas WHERE id_carteira = $id_carteira";

                if (DBExecute($link, $query)) {
                    $response['success'] = true;
                    $response['message'] = "Vacina removida com sucesso!";
                } else {
                    $response['message'] = "Erro ao remover vacina: " . mysqli_error($link);
                }
            }
            break;

        // ACTIONS: Módulo de Internação Veterinária
        case 'save_internacao':
            if (!AppHelper::isVetMode()) {
                $response['message'] = "Modo Veterinário desativado.";
                break;
            }
            $id_internacao = $_POST['id_internacao'] ?? '';
            $id_pet = $_POST['id_pet'] ?? '';
            $id_vet = $_POST['id_vet'] ?? NULL;
            $data_internacao = $_POST['data_internacao'] ?? date('Y-m-d H:i:s');
            $data_alta = !empty($_POST['data_alta']) ? $_POST['data_alta'] : NULL;
            $suspeita_clinica = $_POST['suspeita_clinica'] ?? '';
            $status = $_POST['status'] ?? 'internado';
            $observacoes = $_POST['observacoes'] ?? '';

            if (empty($id_pet) || empty($data_internacao)) {
                $response['message'] = "Pet e Data da Internação são obrigatórios.";
            } else {
                $id_pet = (int) $id_pet;
                $id_vet_val = !empty($id_vet) ? (int)$id_vet : "NULL";
                $data_internacao_val = mysqli_real_escape_string($link, $data_internacao);
                $data_alta_val = $data_alta ? "'" . mysqli_real_escape_string($link, $data_alta) . "'" : "NULL";
                $suspeita_val = mysqli_real_escape_string($link, $suspeita_clinica);
                $status_val = mysqli_real_escape_string($link, $status);
                $obs_val = mysqli_real_escape_string($link, $observacoes);

                if (!empty($id_internacao)) {
                    $id_int = (int) $id_internacao;
                    $query = "UPDATE Internacoes SET 
                                id_vet = $id_vet_val, 
                                data_internacao = '$data_internacao_val', 
                                data_alta = $data_alta_val, 
                                suspeita_clinica = '$suspeita_val', 
                                status = '$status_val', 
                                observacoes = '$obs_val' 
                              WHERE id_internacao = $id_int";
                    if (DBExecute($link, $query)) {
                        $response['success'] = true;
                        $response['message'] = "Internação atualizada com sucesso!";
                        $response['id_internacao'] = $id_int;
                    } else {
                        $response['message'] = "Erro ao atualizar internação: " . mysqli_error($link);
                    }
                } else {
                    $query = "INSERT INTO Internacoes (id_pet, id_vet, data_internacao, data_alta, suspeita_clinica, status, observacoes) 
                              VALUES ($id_pet, $id_vet_val, '$data_internacao_val', $data_alta_val, '$suspeita_val', '$status_val', '$obs_val')";
                    if (DBExecute($link, $query)) {
                        $new_id = mysqli_insert_id($link);
                        // Auto-criar Dia 1 se não houver
                        $data_hoje = date('Y-m-d', strtotime($data_internacao));
                        DBExecute($link, "INSERT INTO InternacaoDias (id_internacao, data_dia) VALUES ($new_id, '$data_hoje')");
                        
                        $response['success'] = true;
                        $response['message'] = "Internação cadastrada com sucesso!";
                        $response['id_internacao'] = $new_id;
                    } else {
                        $response['message'] = "Erro ao cadastrar internação: " . mysqli_error($link);
                    }
                }
            }
            break;

        case 'delete_internacao':
            if (!AppHelper::isVetMode()) {
                $response['message'] = "Modo Veterinário desativado.";
                break;
            }
            $id_internacao = $_POST['id_internacao'] ?? '';
            if (empty($id_internacao)) {
                $response['message'] = "ID da internação é obrigatório.";
            } else {
                $id_int = (int) $id_internacao;
                if (DBExecute($link, "DELETE FROM Internacoes WHERE id_internacao = $id_int")) {
                    $response['success'] = true;
                    $response['message'] = "Internação removida com sucesso!";
                } else {
                    $response['message'] = "Erro ao remover internação: " . mysqli_error($link);
                }
            }
            break;

        case 'save_internacao_dia':
            if (!AppHelper::isVetMode()) {
                $response['message'] = "Modo Veterinário desativado.";
                break;
            }
            $id_dia = $_POST['id_dia'] ?? '';
            $id_internacao = $_POST['id_internacao'] ?? '';
            $data_dia = $_POST['data_dia'] ?? date('Y-m-d');
            $soro = $_POST['soro'] ?? '';
            $volume = $_POST['volume'] ?? '';
            $frequencia = $_POST['frequencia'] ?? '';
            $observacoes = $_POST['observacoes'] ?? '';

            if (empty($id_internacao) || empty($data_dia)) {
                $response['message'] = "Internação e Data do Dia são obrigatórios.";
            } else {
                $id_int = (int) $id_internacao;
                $data_dia_val = mysqli_real_escape_string($link, $data_dia);
                $soro_val = mysqli_real_escape_string($link, $soro);
                $volume_val = mysqli_real_escape_string($link, $volume);
                $freq_val = mysqli_real_escape_string($link, $frequencia);
                $obs_val = mysqli_real_escape_string($link, $observacoes);

                if (!empty($id_dia)) {
                    $id_d = (int) $id_dia;
                    $query = "UPDATE InternacaoDias SET 
                                data_dia = '$data_dia_val', 
                                soro = '$soro_val', 
                                volume = '$volume_val', 
                                frequencia = '$freq_val', 
                                observacoes = '$obs_val' 
                              WHERE id_dia = $id_d";
                    if (DBExecute($link, $query)) {
                        $response['success'] = true;
                        $response['message'] = "Ficha do dia atualizada!";
                        $response['id_dia'] = $id_d;
                    } else {
                        $response['message'] = "Erro ao atualizar dia: " . mysqli_error($link);
                    }
                } else {
                    $query = "INSERT INTO InternacaoDias (id_internacao, data_dia, soro, volume, frequencia, observacoes) 
                              VALUES ($id_int, '$data_dia_val', '$soro_val', '$volume_val', '$freq_val', '$obs_val')";
                    if (DBExecute($link, $query)) {
                        $response['success'] = true;
                        $response['message'] = "Dia de internação adicionado!";
                        $response['id_dia'] = mysqli_insert_id($link);
                    } else {
                        $response['message'] = "Erro ao adicionar dia: " . mysqli_error($link);
                    }
                }
            }
            break;

        case 'delete_internacao_dia':
            if (!AppHelper::isVetMode()) {
                $response['message'] = "Modo Veterinário desativado.";
                break;
            }
            $id_dia = $_POST['id_dia'] ?? '';
            if (empty($id_dia)) {
                $response['message'] = "ID do dia é obrigatório.";
            } else {
                $id_d = (int) $id_dia;
                if (DBExecute($link, "DELETE FROM InternacaoDias WHERE id_dia = $id_d")) {
                    $response['success'] = true;
                    $response['message'] = "Dia removido com sucesso!";
                } else {
                    $response['message'] = "Erro ao remover dia: " . mysqli_error($link);
                }
            }
            break;

        case 'save_internacao_medicacao':
            if (!AppHelper::isVetMode()) {
                $response['message'] = "Modo Veterinário desativado.";
                break;
            }
            $id_medicacao = $_POST['id_medicacao'] ?? '';
            $id_dia = $_POST['id_dia'] ?? '';
            $medicacao = trim($_POST['medicacao'] ?? '');
            $dose = trim($_POST['dose'] ?? '');
            $via = trim($_POST['via'] ?? '');
            $horarios_json = $_POST['horarios'] ?? '[]';

            if (empty($id_dia) || empty($medicacao)) {
                $response['message'] = "Dia da Ficha e Nome da Medicação são obrigatórios.";
            } else {
                $id_d = (int) $id_dia;
                $med_val = mysqli_real_escape_string($link, $medicacao);
                $dose_val = mysqli_real_escape_string($link, $dose);
                $via_val = mysqli_real_escape_string($link, $via);

                if (is_array($horarios_json)) {
                    $horarios_json = json_encode($horarios_json);
                }
                $horarios_val = mysqli_real_escape_string($link, $horarios_json);

                if (!empty($id_medicacao)) {
                    $id_m = (int) $id_medicacao;
                    $query = "UPDATE InternacaoMedicacoes SET 
                                medicacao = '$med_val', 
                                dose = '$dose_val', 
                                via = '$via_val', 
                                horarios = '$horarios_val' 
                              WHERE id_medicacao = $id_m";
                    if (DBExecute($link, $query)) {
                        $response['success'] = true;
                        $response['message'] = "Medicação atualizada!";
                        $response['id_medicacao'] = $id_m;
                    } else {
                        $response['message'] = "Erro ao atualizar medicação: " . mysqli_error($link);
                    }
                } else {
                    $query = "INSERT INTO InternacaoMedicacoes (id_dia, medicacao, dose, via, horarios) 
                              VALUES ($id_d, '$med_val', '$dose_val', '$via_val', '$horarios_val')";
                    if (DBExecute($link, $query)) {
                        $response['success'] = true;
                        $response['message'] = "Medicação adicionada!";
                        $response['id_medicacao'] = mysqli_insert_id($link);
                    } else {
                        $response['message'] = "Erro ao adicionar medicação: " . mysqli_error($link);
                    }
                }
            }
            break;

        case 'delete_internacao_medicacao':
            if (!AppHelper::isVetMode()) {
                $response['message'] = "Modo Veterinário desativado.";
                break;
            }
            $id_medicacao = $_POST['id_medicacao'] ?? '';
            if (empty($id_medicacao)) {
                $response['message'] = "ID da medicação é obrigatório.";
            } else {
                $id_m = (int) $id_medicacao;
                if (DBExecute($link, "DELETE FROM InternacaoMedicacoes WHERE id_medicacao = $id_m")) {
                    $response['success'] = true;
                    $response['message'] = "Medicação removida!";
                } else {
                    $response['message'] = "Erro ao remover medicação: " . mysqli_error($link);
                }
            }
            break;

        case 'get_internacao_details':
            if (!AppHelper::isVetMode()) {
                $response['message'] = "Modo Veterinário desativado.";
                break;
            }
            $id_internacao = (int)($_POST['id_internacao'] ?? 0);
            $q_int = "SELECT i.*, v.nome as vet_nome, v.crmv as vet_crmv 
                      FROM Internacoes i 
                      LEFT JOIN Veterinarios v ON i.id_vet = v.id_vet 
                      WHERE i.id_internacao = $id_internacao";
            $r_int = DBExecute($link, $q_int);
            if ($r_int && mysqli_num_rows($r_int) > 0) {
                $int_data = mysqli_fetch_assoc($r_int);
                $dias_data = [];
                $q_d = "SELECT * FROM InternacaoDias WHERE id_internacao = $id_internacao ORDER BY data_dia ASC";
                $r_d = DBExecute($link, $q_d);
                if ($r_d) {
                    while ($d = mysqli_fetch_assoc($r_d)) {
                        $id_d = $d['id_dia'];
                        $meds = [];
                        $q_m = "SELECT * FROM InternacaoMedicacoes WHERE id_dia = $id_d ORDER BY ordem ASC, id_medicacao ASC";
                        $r_m = DBExecute($link, $q_m);
                        if ($r_m) {
                            while ($m = mysqli_fetch_assoc($r_m)) {
                                $meds[] = $m;
                            }
                        }
                        $d['medicacoes'] = $meds;
                        $dias_data[] = $d;
                    }
                }
                $response['success'] = true;
                $response['internacao'] = $int_data;
                $response['dias'] = $dias_data;
            } else {
                $response['message'] = "Internação não encontrada.";
            }
            break;

        // NOVA ACTION: Configuração Fiscal
        case 'save_config_fiscal':
            // Recebe dados do POST
            $id_config = $_POST['id_config'] ?? '';
            $razao_social = $_POST['razao_social'] ?? '';
            $nome_fantasia = $_POST['nome_fantasia'] ?? '';
            $cnpj = $_POST['cnpj'] ?? '';
            $inscricao_municipal = $_POST['inscricao_municipal'] ?? '';
            $codigo_municipio = $_POST['codigo_municipio'] ?? '';
            $regime_tributario = $_POST['regime_tributario'] ?? 'simples';
            $optante_simples = isset($_POST['optante_simples']) ? 1 : 0;
            $modulo_fiscal_ativo = isset($_POST['modulo_fiscal_ativo']) ? 1 : 0;
            $permitir_cadastro_sem_cpf = isset($_POST['permitir_cadastro_sem_cpf']) ? 1 : 0;
            $ambiente_padrao = $_POST['ambiente_padrao'] ?? 'homologacao';
            $serie_rps = $_POST['serie_rps'] ?? '8';
            $ultimo_rps_homologacao = $_POST['ultimo_rps_homologacao'] ?? 0;
            $ultimo_rps_producao = $_POST['ultimo_rps_producao'] ?? 0;
            $nfse_provider = in_array($_POST['nfse_provider'] ?? '', ['legacy', 'nacional', 'sefin_nacional']) ? $_POST['nfse_provider'] : 'nacional';
            $serie_dps = preg_replace('/\D/', '', $_POST['serie_dps'] ?? '1') ?: '1';
            $ultimo_dps_homologacao = (int)($_POST['ultimo_dps_homologacao'] ?? 0);
            $ultimo_dps_producao = (int)($_POST['ultimo_dps_producao'] ?? 0);
            $caminho_certificado = $_POST['caminho_certificado'] ?? '';
            $senha_certificado = $_POST['senha_certificado'] ?? '';
            $landing_page_theme = $_POST['landing_page_theme'] ?? 'default';
            $landing_page_path = $_POST['landing_page_path'] ?? '';
            $banho_checkin_foto_ativo = isset($_POST['banho_checkin_foto_ativo']) ? 1 : 0;
            $banho_capacidade_simultanea = (isset($_POST['banho_capacidade_simultanea']) && $_POST['banho_capacidade_simultanea'] !== '') ? (int)$_POST['banho_capacidade_simultanea'] : 2;
            $nacional_sql_part = ", nfse_provider = '$nfse_provider', serie_dps = '$serie_dps', ultimo_dps_homologacao = '$ultimo_dps_homologacao', ultimo_dps_producao = '$ultimo_dps_producao'";

            if (empty($razao_social) || empty($cnpj) || ($modulo_fiscal_ativo == 1 && empty($inscricao_municipal))) {
                $response['message'] = "Razão Social, CNPJ e Inscrição Municipal são obrigatórios para emissão fiscal.";
            } else {
                $razao_social = mysqli_real_escape_string($link, $razao_social);
                $nome_fantasia = mysqli_real_escape_string($link, $nome_fantasia);
                $cnpj = mysqli_real_escape_string($link, $cnpj);
                $inscricao_municipal = mysqli_real_escape_string($link, $_POST['inscricao_municipal'] ?? '');
                $inscricao_estadual = mysqli_real_escape_string($link, $_POST['inscricao_estadual'] ?? '');
                $codigo_municipio = mysqli_real_escape_string($link, $_POST['codigo_municipio'] ?? '');
                $regime_tributario = mysqli_real_escape_string($link, $regime_tributario);
                $ambiente_padrao = mysqli_real_escape_string($link, $ambiente_padrao);
                $serie_rps = mysqli_real_escape_string($link, $serie_rps);
                $ultimo_rps_homologacao = (int) $ultimo_rps_homologacao;
                $ultimo_rps_producao = (int) $ultimo_rps_producao;
                $telefone = mysqli_real_escape_string($link, $_POST['telefone'] ?? '');
                $endereco = mysqli_real_escape_string($link, $_POST['endereco'] ?? '');
                $numero = mysqli_real_escape_string($link, $_POST['numero'] ?? '');
                $complemento = mysqli_real_escape_string($link, $_POST['complemento'] ?? '');
                $bairro = mysqli_real_escape_string($link, $_POST['bairro'] ?? '');
                $cep = mysqli_real_escape_string($link, $_POST['cep'] ?? '');
                $uf = mysqli_real_escape_string($link, $_POST['uf'] ?? '');
                $landing_page_theme = mysqli_real_escape_string($link, $landing_page_theme);
                $landing_page_path = mysqli_real_escape_string($link, $landing_page_path);

                // --- LOGO UPLOAD ---
                $logo_url_update = "";
                if (isset($_FILES['arquivo_logo']) && $_FILES['arquivo_logo']['error'] === UPLOAD_ERR_OK) {
                    $ext = strtolower(pathinfo($_FILES['arquivo_logo']['name'], PATHINFO_EXTENSION));
                    if (in_array($ext, ['jpg', 'jpeg', 'jfif', 'png', 'webp'])) {
                        $uploadLogoDir = __DIR__ . '/assets/';
                        if (!is_dir($uploadLogoDir))
                            mkdir($uploadLogoDir, 0755, true);

                        $newLogoName = 'logo_empresa.png'; // Sempre salvar como PNG ou manter original? 
                        // User requested overwrite. Let's fix name.
                        // Convert to preferred ext or keep orig? Using orig ext allow overwrite but user said "overwrite same file".
                        // If user uploads png then jpg, we might have 2 files if we use extension.
                        // Let's force a name 'logo_empresa' and extension.
                        // Better: 'logo_empresa_TIMESTAMP.ext' and store in DB? 
                        // User said: "sobrescrever o mesmo arquivo ... pra não ficar sobrando nada".
                        // So 'assets/logo_empresa.png' (if we convert) or just 'assets/logo_empresa.ext'.
                        // Let's use 'assets/logo_empresa.png' and just support that or strictly use uploaded ext?
                        // Simple: 'logo_empresa.png' (assuming usually png/jpg). 

                        // Actually, let's stick to 'logo_empresa.png' for simplicity in print templates.
                        // If uploaded is JPG, it's fine to rename to .png? No, bad for mime.
                        // Let's try to detect valid image. 
                        // "logo_empresa" + ext. But then we have multiple.
                        // Cleanup: remove any glob('assets/logo_empresa.*')?

                        $tmpLogo = $_FILES['arquivo_logo']['tmp_name'];
                        $bucketUrl = StorageMigrationHelper::getBucketUrl($link);
                        $uploadCloudOk = false;

                        if (!empty($bucketUrl)) {
                            $cloudKey = 'logos/logo_empresa_' . time() . '.' . $ext;
                            $upRes = StorageMigrationHelper::uploadToOracle($bucketUrl, $cloudKey, $tmpLogo);
                            if ($upRes['success']) {
                                $logo_url_update = $upRes['public_url'];
                                $uploadCloudOk = true;
                            }
                        }

                        if (!$uploadCloudOk) {
                            $baseLogo = $uploadLogoDir . 'logo_empresa';
                            array_map('unlink', glob($baseLogo . '.*'));
                            $destLogo = $baseLogo . '.' . $ext;
                            if (move_uploaded_file($tmpLogo, $destLogo)) {
                                $logo_url_update = 'assets/logo_empresa.' . $ext;
                            }
                        }
                    }
                }

                $logo_sql_part = "";
                if (!empty($logo_url_update)) {
                    $logo_url_update_safe = mysqli_real_escape_string($link, $logo_url_update);
                    $logo_sql_part = ", logo_url = '$logo_url_update_safe'";
                }

                // --- FILE UPLOAD (PFX - BASE64) ---
                $pfxContentForValidation = null;
                $certificado_pfx_base64 = '';
                $pfx_sql_part = "";

                if (isset($_FILES['arquivo_pfx']) && $_FILES['arquivo_pfx']['error'] === UPLOAD_ERR_OK) {
                    $ext = pathinfo($_FILES['arquivo_pfx']['name'], PATHINFO_EXTENSION);
                    if (strtolower($ext) !== 'pfx') {
                        $response['message'] = "Erro: Apenas arquivos .pfx são permitidos.";
                        break;
                    }

                    $pfxContent = file_get_contents($_FILES['arquivo_pfx']['tmp_name']);
                    if ($pfxContent === false || strlen($pfxContent) === 0) {
                        $response['message'] = "Erro: O arquivo .pfx enviado está vazio.";
                        break;
                    }

                    $certificado_pfx_base64 = base64_encode($pfxContent);
                    $pfxContentForValidation = $pfxContent;
                    $pfxBase64Safe = mysqli_real_escape_string($link, $certificado_pfx_base64);
                    $pfx_sql_part = ", certificado_pfx_base64 = '$pfxBase64Safe'";
                } elseif (!empty($id_config) && !empty($senha_certificado)) {
                    // Se não houve upload novo mas foi enviada nova senha, busca o PFX existente do banco para validar
                    $qPfx = "SELECT certificado_pfx_base64, caminho_certificado FROM ConfiguracoesEmissor WHERE id_config = '$id_config' LIMIT 1";
                    $rPfx = DBExecute($link, $qPfx);
                    if ($rPfx && $rowPfx = mysqli_fetch_assoc($rPfx)) {
                        if (!empty($rowPfx['certificado_pfx_base64'])) {
                            $pfxContentForValidation = base64_decode($rowPfx['certificado_pfx_base64']);
                        } elseif (!empty($rowPfx['caminho_certificado'])) {
                            $pfxPath = dirname(__DIR__) . '/' . $rowPfx['caminho_certificado'];
                            if (file_exists($pfxPath)) {
                                $pfxContentForValidation = file_get_contents($pfxPath);
                            }
                        }
                    }
                }

                // --- VALIDATE CERTIFICATE ---
                if ($pfxContentForValidation && !empty($senha_certificado)) {
                    $certs = [];
                    if (!openssl_pkcs12_read($pfxContentForValidation, $certs, $senha_certificado)) {
                        $response['message'] = "Erro de validação do Certificado: Senha incorreta ou arquivo inválido.";
                        break;
                    }
                }

                $caminho_certificado = mysqli_real_escape_string($link, $caminho_certificado);

                // --- INTER CERTIFICATES UPLOAD (BASE64) ---
                $api_inter_cert_base64 = '';
                $api_inter_key_base64 = '';
                $api_inter_ca_base64 = '';

                // Handle CRT upload
                if (isset($_FILES['arquivo_inter_crt']) && $_FILES['arquivo_inter_crt']['error'] === UPLOAD_ERR_OK) {
                    $ext = pathinfo($_FILES['arquivo_inter_crt']['name'], PATHINFO_EXTENSION);
                    if (strtolower($ext) !== 'crt') {
                        $response['message'] = "Erro: Arquivo do certificado Inter deve ser .crt";
                        break;
                    }
                    $content = file_get_contents($_FILES['arquivo_inter_crt']['tmp_name']);
                    if ($content === false || strlen($content) === 0) {
                        $response['message'] = "Erro: Arquivo .crt do Inter está vazio.";
                        break;
                    }
                    $api_inter_cert_base64 = base64_encode($content);
                }

                // Handle KEY upload
                if (isset($_FILES['arquivo_inter_key']) && $_FILES['arquivo_inter_key']['error'] === UPLOAD_ERR_OK) {
                    $ext = pathinfo($_FILES['arquivo_inter_key']['name'], PATHINFO_EXTENSION);
                    if (strtolower($ext) !== 'key') {
                        $response['message'] = "Erro: Arquivo de chave Inter deve ser .key";
                        break;
                    }
                    $content = file_get_contents($_FILES['arquivo_inter_key']['tmp_name']);
                    if ($content === false || strlen($content) === 0) {
                        $response['message'] = "Erro: Arquivo .key do Inter está vazio.";
                        break;
                    }
                    $api_inter_key_base64 = base64_encode($content);
                }

                // Handle CA upload
                if (isset($_FILES['arquivo_inter_ca']) && $_FILES['arquivo_inter_ca']['error'] === UPLOAD_ERR_OK) {
                    $ext = pathinfo($_FILES['arquivo_inter_ca']['name'], PATHINFO_EXTENSION);
                    if (strtolower($ext) !== 'crt') {
                        $response['message'] = "Erro: Arquivo CA do Inter deve ser .crt";
                        break;
                    }
                    $content = file_get_contents($_FILES['arquivo_inter_ca']['tmp_name']);
                    if ($content === false || strlen($content) === 0) {
                        $response['message'] = "Erro: Arquivo CA do Inter está vazio.";
                        break;
                    }
                    $api_inter_ca_base64 = base64_encode($content);
                }

                // Prepared DB updates for Inter Files
                $inter_files_sql_part = "";
                if (!empty($api_inter_cert_base64)) {
                    $api_inter_cert_base64_safe = mysqli_real_escape_string($link, $api_inter_cert_base64);
                    $inter_files_sql_part .= ", api_inter_cert_base64 = '$api_inter_cert_base64_safe'";
                }
                if (!empty($api_inter_key_base64)) {
                    $api_inter_key_base64_safe = mysqli_real_escape_string($link, $api_inter_key_base64);
                    $inter_files_sql_part .= ", api_inter_key_base64 = '$api_inter_key_base64_safe'";
                }
                if (!empty($api_inter_ca_base64)) {
                    $api_inter_ca_base64_safe = mysqli_real_escape_string($link, $api_inter_ca_base64);
                    $inter_files_sql_part .= ", api_inter_ca_base64 = '$api_inter_ca_base64_safe'";
                }

                // Novos Campos de Integração
                $api_inter_client_id = mysqli_real_escape_string($link, trim((string)($_POST['api_inter_client_id'] ?? '')));
                $api_inter_client_secret_raw = trim((string)($_POST['api_inter_client_secret'] ?? ''));
                $api_inter_chave_pix = mysqli_real_escape_string($link, trim((string)($_POST['api_inter_chave_pix'] ?? '')));
                $api_inter_conta_corrente = mysqli_real_escape_string($link, trim((string)($_POST['api_inter_conta_corrente'] ?? '')));

                $api_oracle_user = mysqli_real_escape_string($link, $_POST['api_oracle_user'] ?? '');
                $api_oracle_url = mysqli_real_escape_string($link, $_POST['api_oracle_url'] ?? '');
                $api_oracle_password_raw = $_POST['api_oracle_password'] ?? '';

                $google_oauth_client_id = mysqli_real_escape_string($link, $_POST['google_oauth_client_id'] ?? '');
                $google_oauth_client_secret_raw = $_POST['google_oauth_client_secret'] ?? '';

                $email_fatura_template_id = !empty($_POST['email_fatura_template_id']) ? (int)$_POST['email_fatura_template_id'] : 'NULL';
                $email_fatura_template_id_val = ($email_fatura_template_id === 'NULL') ? 'NULL' : $email_fatura_template_id;

                // Encrypt Passwords if provided
                $senha_sql_part = "";
                if (!empty($senha_certificado)) {
                    $enc = EncryptionHelper::encrypt($senha_certificado);
                    $senha_sql_part = ", senha_certificado = '$enc'";
                }

                $inter_secret_sql_part = "";
                if (!empty($api_inter_client_secret_raw)) {
                    $enc = EncryptionHelper::encrypt($api_inter_client_secret_raw);
                    $inter_secret_sql_part = ", api_inter_client_secret = '$enc'";
                }

                $oracle_pass_sql_part = "";
                if (!empty($api_oracle_password_raw)) {
                    $enc = EncryptionHelper::encrypt($api_oracle_password_raw);
                    $oracle_pass_sql_part = ", api_oracle_password = '$enc'";
                }

                $google_secret_sql_part = "";
                if (!empty($google_oauth_client_secret_raw)) {
                    $enc = EncryptionHelper::encrypt($google_oauth_client_secret_raw);
                    $google_secret_sql_part = ", google_oauth_client_secret = '$enc'";
                }

                // Handle Google JSON Upload
                $google_json_sql_part = "";
                if (isset($_FILES['arquivo_google_json']) && $_FILES['arquivo_google_json']['error'] === UPLOAD_ERR_OK) {
                    $jsonContent = file_get_contents($_FILES['arquivo_google_json']['tmp_name']);
                    if (json_decode($jsonContent)) {
                        $enc = EncryptionHelper::encrypt($jsonContent);
                        $google_json_sql_part = ", google_service_account_json = '$enc'";
                    } else {
                        $response['message'] = "Erro: Arquivo Google Service Account inválido (não é um JSON).";
                        break;
                    }
                }

                // --- CONFIGURAÇÃO SSH DEPLOY ---
                $ssh_host = mysqli_real_escape_string($link, trim((string)($_POST['ssh_host'] ?? '172.17.0.1')));
                $ssh_port = (int)($_POST['ssh_port'] ?? 22);
                $ssh_user = mysqli_real_escape_string($link, trim((string)($_POST['ssh_user'] ?? 'root')));
                $ssh_workdir = mysqli_real_escape_string($link, trim((string)($_POST['ssh_workdir'] ?? '/var/www/html')));
                $ssh_key_pem_raw = trim((string)($_POST['ssh_key_pem'] ?? ''));

                if (isset($_FILES['arquivo_ssh_key']) && $_FILES['arquivo_ssh_key']['error'] === UPLOAD_ERR_OK) {
                    $uploadedSshKey = file_get_contents($_FILES['arquivo_ssh_key']['tmp_name']);
                    if (!empty($uploadedSshKey)) {
                        $ssh_key_pem_raw = trim($uploadedSshKey);
                    }
                }

                $ssh_key_sql_part = "";
                if (!empty($ssh_key_pem_raw)) {
                    $encSshKey = EncryptionHelper::encrypt($ssh_key_pem_raw);
                    $encSshKeySafe = mysqli_real_escape_string($link, $encSshKey);
                    $ssh_key_sql_part = ", ssh_key_pem = '$encSshKeySafe'";
                }

                // --- VERIFICAÇÃO E CRIAÇÃO AUTOMÁTICA DE COLUNAS ---
                $chkBanhoCol = DBExecute($link, "SHOW COLUMNS FROM ConfiguracoesEmissor LIKE 'banho_checkin_foto_ativo'");
                if ($chkBanhoCol && mysqli_num_rows($chkBanhoCol) == 0) {
                    @DBExecute($link, "ALTER TABLE ConfiguracoesEmissor ADD COLUMN banho_checkin_foto_ativo TINYINT DEFAULT 0");
                    @DBExecute($link, "ALTER TABLE ConfiguracoesEmissor ADD COLUMN banho_capacidade_simultanea INT DEFAULT 2");
                }

                $chkNacCol = DBExecute($link, "SHOW COLUMNS FROM ConfiguracoesEmissor LIKE 'nfse_provider'");
                if ($chkNacCol && mysqli_num_rows($chkNacCol) == 0) {
                    @DBExecute($link, "ALTER TABLE ConfiguracoesEmissor ADD COLUMN nfse_provider VARCHAR(20) DEFAULT 'legacy'");
                    @DBExecute($link, "ALTER TABLE ConfiguracoesEmissor ADD COLUMN serie_dps VARCHAR(10) DEFAULT '1'");
                    @DBExecute($link, "ALTER TABLE ConfiguracoesEmissor ADD COLUMN ultimo_dps_homologacao INT DEFAULT 0");
                    @DBExecute($link, "ALTER TABLE ConfiguracoesEmissor ADD COLUMN ultimo_dps_producao INT DEFAULT 0");
                }

                // --- CONFIGURAÇÃO INFINITEPAY E DEMAIS INTEGRAÇÕES ---
                $chkInfCol = DBExecute($link, "SHOW COLUMNS FROM ConfiguracoesEmissor LIKE 'infinitepay_ativo'");
                if ($chkInfCol && mysqli_num_rows($chkInfCol) == 0) {
                    @DBExecute($link, "ALTER TABLE ConfiguracoesEmissor ADD COLUMN infinitepay_ativo TINYINT DEFAULT 0");
                    @DBExecute($link, "ALTER TABLE ConfiguracoesEmissor ADD COLUMN infinitepay_handle VARCHAR(100) DEFAULT NULL");
                    @DBExecute($link, "ALTER TABLE ConfiguracoesEmissor ADD COLUMN infinitepay_usar_webhook TINYINT DEFAULT 1");
                    @DBExecute($link, "ALTER TABLE ConfiguracoesEmissor ADD COLUMN infinitepay_usar_redirect TINYINT DEFAULT 1");
                    @DBExecute($link, "ALTER TABLE ConfiguracoesEmissor ADD COLUMN infinitepay_detalhar_itens TINYINT DEFAULT 1");
                    @DBExecute($link, "ALTER TABLE ConfiguracoesEmissor ADD COLUMN infinitepay_enviar_cliente TINYINT DEFAULT 1");
                    @DBExecute($link, "ALTER TABLE ConfiguracoesEmissor ADD COLUMN infinitepay_enviar_endereco TINYINT DEFAULT 1");
                }

                $chkIntegCols = DBExecute($link, "SHOW COLUMNS FROM ConfiguracoesEmissor LIKE 'api_inter_ativo'");
                if ($chkIntegCols && mysqli_num_rows($chkIntegCols) == 0) {
                    @DBExecute($link, "ALTER TABLE ConfiguracoesEmissor ADD COLUMN api_inter_ativo TINYINT DEFAULT 1");
                    @DBExecute($link, "ALTER TABLE ConfiguracoesEmissor ADD COLUMN api_oracle_ativo TINYINT DEFAULT 1");
                    @DBExecute($link, "ALTER TABLE ConfiguracoesEmissor ADD COLUMN google_calendar_ativo TINYINT DEFAULT 1");
                    @DBExecute($link, "ALTER TABLE ConfiguracoesEmissor ADD COLUMN google_gmail_ativo TINYINT DEFAULT 1");
                }

                $chkContaDevCol = DBExecute($link, "SHOW COLUMNS FROM ConfiguracoesEmissor LIKE 'contadev_ativo'");
                if ($chkContaDevCol && mysqli_num_rows($chkContaDevCol) == 0) {
                    @DBExecute($link, "ALTER TABLE ConfiguracoesEmissor ADD COLUMN contadev_ativo TINYINT DEFAULT 0");
                }

                $infinitepay_ativo = isset($_POST['infinitepay_ativo']) ? 1 : 0;
                $infinitepay_handle_raw = trim((string)($_POST['infinitepay_handle'] ?? ''));
                $infinitepay_handle = mysqli_real_escape_string($link, ltrim($infinitepay_handle_raw, '$'));
                $infinitepay_usar_webhook = isset($_POST['infinitepay_usar_webhook']) ? 1 : 0;
                $infinitepay_usar_redirect = isset($_POST['infinitepay_usar_redirect']) ? 1 : 0;
                $infinitepay_detalhar_itens = isset($_POST['infinitepay_detalhar_itens']) ? 1 : 0;
                $infinitepay_enviar_cliente = isset($_POST['infinitepay_enviar_cliente']) ? 1 : 0;
                $infinitepay_enviar_endereco = isset($_POST['infinitepay_enviar_endereco']) ? 1 : 0;

                $api_inter_ativo = isset($_POST['api_inter_ativo']) ? 1 : 0;
                $api_oracle_ativo = isset($_POST['api_oracle_ativo']) ? 1 : 0;
                $google_calendar_ativo = isset($_POST['google_calendar_ativo']) ? 1 : 0;
                $google_gmail_ativo = isset($_POST['google_gmail_ativo']) ? 1 : 0;
                $contadev_ativo = isset($_POST['contadev_ativo']) ? 1 : 0;

                if (!empty($id_config)) {
                    // Update
                    $query = "UPDATE ConfiguracoesEmissor SET 
                                razao_social='$razao_social', nome_fantasia='$nome_fantasia', cnpj='$cnpj', 
                                inscricao_municipal='$inscricao_municipal', inscricao_estadual='$inscricao_estadual', codigo_municipio='$codigo_municipio',
                                regime_tributario='$regime_tributario', optante_simples='$optante_simples',
                                modulo_fiscal_ativo='$modulo_fiscal_ativo',
                                permitir_cadastro_sem_cpf='$permitir_cadastro_sem_cpf',
                                ambiente_padrao='$ambiente_padrao', serie_rps='$serie_rps', 
                                ultimo_rps_homologacao='$ultimo_rps_homologacao', ultimo_rps_producao='$ultimo_rps_producao',
                                caminho_certificado='$caminho_certificado',
                                endereco='$endereco', numero='$numero', complemento='$complemento',
                                bairro='$bairro', cep='$cep', uf='$uf', telefone='$telefone',
                                landing_page_theme='$landing_page_theme',
                                landing_page_path='$landing_page_path',
                                banho_checkin_foto_ativo='$banho_checkin_foto_ativo',
                                banho_capacidade_simultanea='$banho_capacidade_simultanea',
                                api_inter_client_id='$api_inter_client_id', 
                                api_inter_chave_pix='$api_inter_chave_pix',
                                api_inter_conta_corrente='$api_inter_conta_corrente',
                                api_oracle_user='$api_oracle_user',
                                api_oracle_url='$api_oracle_url',
                                google_oauth_client_id='$google_oauth_client_id',
                                email_fatura_template_id=$email_fatura_template_id_val,
                                ssh_host='$ssh_host',
                                ssh_port='$ssh_port',
                                ssh_user='$ssh_user',
                                ssh_workdir='$ssh_workdir',
                                infinitepay_ativo='$infinitepay_ativo',
                                infinitepay_handle='$infinitepay_handle',
                                infinitepay_usar_webhook='$infinitepay_usar_webhook',
                                infinitepay_usar_redirect='$infinitepay_usar_redirect',
                                infinitepay_detalhar_itens='$infinitepay_detalhar_itens',
                                infinitepay_enviar_cliente='$infinitepay_enviar_cliente',
                                infinitepay_enviar_endereco='$infinitepay_enviar_endereco',
                                api_inter_ativo='$api_inter_ativo',
                                api_oracle_ativo='$api_oracle_ativo',
                                google_calendar_ativo='$google_calendar_ativo',
                                google_gmail_ativo='$google_gmail_ativo',
                                contadev_ativo='$contadev_ativo'
                                $ssh_key_sql_part
                                $nacional_sql_part
                                $senha_sql_part
                                $pfx_sql_part
                                $inter_secret_sql_part
                                $oracle_pass_sql_part
                                $google_json_sql_part
                                $google_secret_sql_part
                                $inter_files_sql_part
                                $logo_sql_part
                              WHERE id_config='$id_config'";
                } else {
                    // Insert
                    $senha_val = empty($senha_certificado) ? "NULL" : "'" . EncryptionHelper::encrypt($senha_certificado) . "'";
                    $pfx_base64_val = !empty($certificado_pfx_base64) ? "'" . mysqli_real_escape_string($link, $certificado_pfx_base64) . "'" : "NULL";
                    $inter_secret_val = empty($api_inter_client_secret_raw) ? "NULL" : "'" . EncryptionHelper::encrypt($api_inter_client_secret_raw) . "'";
                    $oracle_pass_val = empty($api_oracle_password_raw) ? "NULL" : "'" . EncryptionHelper::encrypt($api_oracle_password_raw) . "'";
                    $google_oauth_secret_val = empty($google_oauth_client_secret_raw) ? "NULL" : "'" . EncryptionHelper::encrypt($google_oauth_client_secret_raw) . "'";

                    // JSON Google
                    $google_json_val = "NULL";
                    if (isset($_FILES['arquivo_google_json']) && $_FILES['arquivo_google_json']['error'] === UPLOAD_ERR_OK) {
                        $jsonContent = file_get_contents($_FILES['arquivo_google_json']['tmp_name']);
                        if (json_decode($jsonContent)) {
                            $google_json_val = "'" . EncryptionHelper::encrypt($jsonContent) . "'";
                        }
                    }

                    // For Insert, we use the variables directly (checked empty above)
                    $api_inter_cert_val = !empty($api_inter_cert_base64) ? "'" . mysqli_real_escape_string($link, $api_inter_cert_base64) . "'" : "NULL";
                    $api_inter_key_val = !empty($api_inter_key_base64) ? "'" . mysqli_real_escape_string($link, $api_inter_key_base64) . "'" : "NULL";
                    $api_inter_ca_val = !empty($api_inter_ca_base64) ? "'" . mysqli_real_escape_string($link, $api_inter_ca_base64) . "'" : "NULL";
                    $logo_val = !empty($logo_url_update) ? "'" . mysqli_real_escape_string($link, $logo_url_update) . "'" : "NULL";

                    $query = "INSERT INTO ConfiguracoesEmissor 
                              (razao_social, nome_fantasia, cnpj, inscricao_municipal, inscricao_estadual, codigo_municipio, 
                               regime_tributario, optante_simples, modulo_fiscal_ativo, permitir_cadastro_sem_cpf, ambiente_padrao, serie_rps, 
                               ultimo_rps_homologacao, ultimo_rps_producao, 
                               caminho_certificado, certificado_pfx_base64, senha_certificado,
                               endereco, numero, complemento, bairro, cep, uf, telefone, logo_url,
                               landing_page_theme, landing_page_path, banho_checkin_foto_ativo, banho_capacidade_simultanea,
                               api_inter_client_id, api_inter_client_secret, 
                               api_inter_chave_pix, api_inter_conta_corrente,
                               api_inter_cert_base64, api_inter_key_base64, api_inter_ca_base64,
                               api_oracle_user, api_oracle_password, api_oracle_url, google_service_account_json,
                               google_oauth_client_id, google_oauth_client_secret, email_fatura_template_id,
                               infinitepay_ativo, infinitepay_handle, infinitepay_usar_webhook, infinitepay_usar_redirect,
                               infinitepay_detalhar_itens, infinitepay_enviar_cliente, infinitepay_enviar_endereco,
                               api_inter_ativo, api_oracle_ativo, google_calendar_ativo, google_gmail_ativo, contadev_ativo)
                               VALUES 
                              ('$razao_social', '$nome_fantasia', '$cnpj', '$inscricao_municipal', '$inscricao_estadual', '$codigo_municipio',
                               '$regime_tributario', '$optante_simples', '$modulo_fiscal_ativo', '$permitir_cadastro_sem_cpf', '$ambiente_padrao', '$serie_rps', 
                               '$ultimo_rps_homologacao', '$ultimo_rps_producao', 
                               '$caminho_certificado', $pfx_base64_val, $senha_val,
                               '$endereco', '$numero', '$complemento', '$bairro', '$cep', '$uf', '$telefone', $logo_val,
                               '$landing_page_theme', '$landing_page_path', '$banho_checkin_foto_ativo', '$banho_capacidade_simultanea',
                               '$api_inter_client_id', $inter_secret_val,
                               '$api_inter_chave_pix', '$api_inter_conta_corrente',
                               $api_inter_cert_val, $api_inter_key_val, $api_inter_ca_val,
                               '$api_oracle_user', $oracle_pass_val, '$api_oracle_url', $google_json_val,
                               '$google_oauth_client_id', $google_oauth_secret_val, $email_fatura_template_id_val,
                               '$infinitepay_ativo', '$infinitepay_handle', '$infinitepay_usar_webhook', '$infinitepay_usar_redirect',
                               '$infinitepay_detalhar_itens', '$infinitepay_enviar_cliente', '$infinitepay_enviar_endereco',
                               '$api_inter_ativo', '$api_oracle_ativo', '$google_calendar_ativo', '$google_gmail_ativo', '$contadev_ativo')";
                }

                if (DBExecute($link, $query)) {
                    $response['success'] = true;
                    $response['message'] = "Configuração Fiscal salva com sucesso!";
                } else {
                    $response['message'] = "Erro ao salvar config: " . mysqli_error($link);
                }
            }
            break;

        case 'gerar_checkout_infinitepay':
            require_once __DIR__ . '/helpers/InfinitePayHelper.php';
            $id_fatura = $_POST['id_fatura'] ?? $_GET['id_fatura'] ?? null;
            $response = InfinitePayHelper::gerarLinkCheckout($link, $id_fatura);
            break;

        case 'verificar_pagamento_infinitepay':
            require_once __DIR__ . '/helpers/InfinitePayHelper.php';
            $id_fatura = $_POST['id_fatura'] ?? $_GET['id_fatura'] ?? null;
            $response = InfinitePayHelper::verificarStatusPagamento($link, $id_fatura);
            break;

        case 'testar_conexao_inter':
            require_once __DIR__ . '/../inter/config.php';
            require_once __DIR__ . '/../inter/api.php';

            try {
                $clientId = trim((string)($_POST['api_inter_client_id'] ?? ''));
                $clientSecretRaw = trim((string)($_POST['api_inter_client_secret'] ?? ''));
                $contaCorrente = trim((string)($_POST['api_inter_conta_corrente'] ?? ''));
                $chavePix = trim((string)($_POST['api_inter_chave_pix'] ?? ''));

                $qDb = "SELECT * FROM ConfiguracoesEmissor LIMIT 1";
                $rDb = DBExecute($link, $qDb);
                $dbCfg = ($rDb && mysqli_num_rows($rDb) > 0) ? mysqli_fetch_assoc($rDb) : [];

                if (empty($clientId) && !empty($dbCfg['api_inter_client_id'])) {
                    $clientId = trim((string)$dbCfg['api_inter_client_id']);
                }

                if (empty($clientSecretRaw) && !empty($dbCfg['api_inter_client_secret'])) {
                    try {
                        $dec = EncryptionHelper::decrypt($dbCfg['api_inter_client_secret']);
                        $clientSecretRaw = ($dec && strlen(trim($dec)) > 0) ? trim($dec) : trim((string)$dbCfg['api_inter_client_secret']);
                    } catch (Exception $e) {
                        $clientSecretRaw = trim((string)$dbCfg['api_inter_client_secret']);
                    }
                }

                if (empty($clientId)) {
                    throw new Exception("Client ID do Banco Inter não foi informado.");
                }
                if (empty($clientSecretRaw)) {
                    throw new Exception("Client Secret do Banco Inter não foi informado.");
                }

                // Certificados: verifica se foram enviados no request ou se já estão no banco
                $certContent = null;
                if (isset($_FILES['arquivo_inter_crt']) && $_FILES['arquivo_inter_crt']['error'] === UPLOAD_ERR_OK) {
                    $certContent = file_get_contents($_FILES['arquivo_inter_crt']['tmp_name']);
                } elseif (!empty($dbCfg['api_inter_cert_base64'])) {
                    $certContent = base64_decode($dbCfg['api_inter_cert_base64']);
                }

                $keyContent = null;
                if (isset($_FILES['arquivo_inter_key']) && $_FILES['arquivo_inter_key']['error'] === UPLOAD_ERR_OK) {
                    $keyContent = file_get_contents($_FILES['arquivo_inter_key']['tmp_name']);
                } elseif (!empty($dbCfg['api_inter_key_base64'])) {
                    $keyContent = base64_decode($dbCfg['api_inter_key_base64']);
                }

                $caContent = null;
                if (isset($_FILES['arquivo_inter_ca']) && $_FILES['arquivo_inter_ca']['error'] === UPLOAD_ERR_OK) {
                    $caContent = file_get_contents($_FILES['arquivo_inter_ca']['tmp_name']);
                } elseif (!empty($dbCfg['api_inter_ca_base64'])) {
                    $caContent = base64_decode($dbCfg['api_inter_ca_base64']);
                }

                if (empty($certContent)) {
                    throw new Exception("Arquivo Certificado (.crt) do Banco Inter não foi enviado ou não está cadastrado.");
                }
                if (empty($keyContent)) {
                    throw new Exception("Arquivo Chave (.key) do Banco Inter não foi enviado ou não está cadastrado.");
                }

                // Cria arquivos temporários para o teste
                $tempCert = inter_get_temp_cert_file(base64_encode($certContent), 'test_crt_');
                $tempKey = inter_get_temp_cert_file(base64_encode($keyContent), 'test_key_');
                $tempCa = !empty($caContent) ? inter_get_temp_cert_file(base64_encode($caContent), 'test_ca_') : '';

                // Monta config temporária
                $testConfig = [
                    'url_token' => 'https://cdpj.partners.bancointer.com.br/oauth/v2/token',
                    'url_pix_base' => 'https://cdpj.partners.bancointer.com.br/pix/v2',
                    'client_id' => $clientId,
                    'client_secret' => $clientSecretRaw,
                    'conta_corrente' => $contaCorrente ?: ($dbCfg['api_inter_conta_corrente'] ?? ''),
                    'chave_pix' => $chavePix ?: ($dbCfg['api_inter_chave_pix'] ?? ''),
                    'scope' => 'cob.write cob.read cobv.write cobv.read lotecobv.write lotecobv.read pix.write pix.read webhook.write webhook.read payloadlocation.write payloadlocation.read payloadlocationrec.write payloadlocationrec.read rec.write rec.read cobr.write cobr.read boleto-cobranca.read boleto-cobranca.write extrato.read pagamento-pix.read webhook-banking.read webhook-banking.write',
                    'token_validity_seconds' => 3600
                ];

                // Testa obtenção de token OAuth2 forçando renovação
                $token = getInterAccessToken($testConfig, $tempCert, $tempKey, $tempCa, true);

                $response['success'] = true;
                $response['message'] = "Autenticação OAuth2 no Banco Inter realizada com SUCESSO! Certificados mTLS e credenciais válidos.";
                $response['token_preview'] = substr($token, 0, 15) . '...';
            } catch (Exception $e) {
                $response['success'] = false;
                $response['message'] = $e->getMessage();
            }
            break;

        case 'get_config_fiscal':
            // Pega a primeira configuração encontrada
            $query = "SELECT * FROM ConfiguracoesEmissor LIMIT 1";
            $result = DBExecute($link, $query);
            if ($result && mysqli_num_rows($result) > 0) {
                $row = mysqli_fetch_assoc($result);

                // --- VALIDATE CERTIFICATE ON LOAD ---
                $certStatus = ['valid' => false, 'message' => 'Nenhum certificado configurado.', 'days_remaining' => 0];

                $hasPfx = !empty($row['certificado_pfx_base64']) || !empty($row['caminho_certificado']);
                if ($hasPfx && !empty($row['senha_certificado'])) {
                    $pfxContent = null;
                    if (!empty($row['certificado_pfx_base64'])) {
                        $pfxContent = base64_decode($row['certificado_pfx_base64']);
                    } elseif (!empty($row['caminho_certificado'])) {
                        $pfxPath = dirname(__DIR__) . '/' . $row['caminho_certificado'];
                        if (file_exists($pfxPath)) {
                            $pfxContent = file_get_contents($pfxPath);
                        }
                    }

                    if ($pfxContent) {
                        try {
                            $certPass = EncryptionHelper::decrypt($row['senha_certificado']);

                            if ($certPass) {
                                $certs = [];
                                if (openssl_pkcs12_read($pfxContent, $certs, $certPass)) {
                                    $data = openssl_x509_parse($certs['cert']);
                                    $validTo = $data['validTo_time_t'];
                                    $daysRemaining = floor(($validTo - time()) / (60 * 60 * 24));

                                    $certStatus['valid'] = ($daysRemaining >= 0);
                                    $certStatus['days_remaining'] = $daysRemaining;
                                    $certStatus['message'] = $certStatus['valid'] ? "Válido (Vence em " . date('d/m/Y', $validTo) . ")" : "Expirado em " . date('d/m/Y', $validTo);
                                    $certStatus['expiration_date'] = date('d/m/Y', $validTo);
                                } else {
                                    $osslErrors = [];
                                    while ($msg = openssl_error_string()) {
                                        $osslErrors[] = $msg;
                                    }
                                    $allOsslErr = implode('; ', $osslErrors);
                                    if (stripos($allOsslErr, 'unsupported') !== false) {
                                        $certStatus['message'] = "OpenSSL 3.0: provider legacy desabilitado no servidor.";
                                    } elseif (stripos($allOsslErr, 'mac verify failure') !== false) {
                                        $certStatus['message'] = "Senha do certificado incorreta (verifique preenchimento automático).";
                                    } else {
                                        $certStatus['message'] = "Senha incorreta ou arquivo corrompido" . ($allOsslErr ? " ({$allOsslErr})" : ".");
                                    }
                                }
                            } else {
                                $certStatus['message'] = "Erro ao descriptografar senha.";
                            }
                        } catch (Exception $e) {
                            $certStatus['message'] = "Erro interno na validação.";
                        }
                    } else {
                        $certStatus['message'] = "Arquivo não encontrado.";
                    }
                }
                $row['cert_validation'] = $certStatus;
                $row['has_certificado_pfx'] = $hasPfx;

                // Flags de presença dos certificados Inter
                $row['has_inter_crt'] = !empty($row['api_inter_cert_base64']) || (!empty($row['api_inter_cert_path']) && file_exists(dirname(__DIR__) . '/' . $row['api_inter_cert_path']));
                $row['has_inter_key'] = !empty($row['api_inter_key_base64']) || (!empty($row['api_inter_key_path']) && file_exists(dirname(__DIR__) . '/' . $row['api_inter_key_path']));
                $row['has_inter_ca'] = !empty($row['api_inter_ca_base64']) || (!empty($row['api_inter_ca_path']) && file_exists(dirname(__DIR__) . '/' . $row['api_inter_ca_path']));

                // Não retorna senhas nem chaves privadas/base64 por segurança
                unset($row['senha_certificado']);
                unset($row['certificado_pfx_base64']);
                unset($row['api_inter_client_secret']);
                unset($row['api_inter_cert_base64']);
                unset($row['api_inter_key_base64']);
                unset($row['api_inter_ca_base64']);
                unset($row['api_oracle_password']);
                unset($row['google_oauth_client_secret']);
                unset($row['google_oauth_refresh_token']);

                $row['google_json_configured'] = !empty($row['google_service_account_json']);
                $row['google_email'] = '';

                if ($row['google_json_configured']) {
                    try {
                        $jsonDecrypted = EncryptionHelper::decrypt($row['google_service_account_json']);
                        $data = json_decode($jsonDecrypted, true);
                        if ($data && isset($data['client_email'])) {
                            $row['google_email'] = $data['client_email'];
                        }
                    } catch (Exception $e) {
                    }
                }

                // Busca templates de documentos para vincular ao e-mail de fatura
                $templates = [];
                $qTemplates = "SELECT id_modelo, titulo FROM ModelosDocumentos WHERE ativo = 1 ORDER BY titulo ASC";
                $resTemplates = DBExecute($link, $qTemplates);
                if ($resTemplates) {
                    while ($t = mysqli_fetch_assoc($resTemplates)) {
                        $templates[] = $t;
                    }
                }
                $row['templates_list'] = $templates;

                // --- STATUS E EXTRAÇÃO DA CHAVE PÚBLICA SSH ---
                $sshStatus = [
                    'has_key' => false,
                    'host' => $row['ssh_host'] ?? '172.17.0.1',
                    'port' => (int)($row['ssh_port'] ?? 22),
                    'user' => $row['ssh_user'] ?? 'root',
                    'workdir' => $row['ssh_workdir'] ?? '/var/www/html',
                    'public_key' => '',
                    'fingerprint_sha256' => '',
                    'fingerprint_md5' => ''
                ];

                if (!empty($row['ssh_key_pem'])) {
                    try {
                        $pemDecrypted = EncryptionHelper::decrypt($row['ssh_key_pem']);
                        if (!empty($pemDecrypted)) {
                            $sshStatus['has_key'] = true;
                            $pubKeyStr = "";

                            // 1. Tenta extração nativa em PHP puro via OpenSSL
                            $resKey = @openssl_pkey_get_private(trim($pemDecrypted));
                            if ($resKey) {
                                $details = openssl_pkey_get_details($resKey);
                                if ($details && isset($details['rsa'])) {
                                    $e = $details['rsa']['e'];
                                    $n = $details['rsa']['n'];

                                    if (ord($e[0]) & 0x80) $e = "\x00" . $e;
                                    if (ord($n[0]) & 0x80) $n = "\x00" . $n;

                                    $type = "ssh-rsa";
                                    $blob = pack("N", strlen($type)) . $type .
                                            pack("N", strlen($e)) . $e .
                                            pack("N", strlen($n)) . $n;

                                    $pubKeyStr = "ssh-rsa " . base64_encode($blob) . " dinovatech-deploy";
                                }
                            }

                            // 2. Se PHP OpenSSL não converteu (ex: formato OPENSSH PRIVATE KEY novo), chama py/ssh.py --get-pubkey
                            if (empty($pubKeyStr)) {
                                $descriptorspec = [
                                    0 => ["pipe", "r"],
                                    1 => ["pipe", "w"],
                                    2 => ["pipe", "w"]
                                ];
                                $pythonCmd = "python3 " . escapeshellarg(__DIR__ . "/py/ssh.py") . " --get-pubkey";
                                $process = @proc_open($pythonCmd, $descriptorspec, $pipes);
                                if (is_resource($process)) {
                                    fwrite($pipes[0], $pemDecrypted);
                                    fclose($pipes[0]);
                                    $pubKeyOutput = stream_get_contents($pipes[1]);
                                    fclose($pipes[1]);
                                    fclose($pipes[2]);
                                    proc_close($process);
                                    $pubKeyStr = trim($pubKeyOutput);
                                }
                            }

                            $sshStatus['public_key'] = $pubKeyStr;

                            // 3. Calcula os Hashes / Fingerprints SSH (SHA256 e MD5)
                            if (!empty($pubKeyStr)) {
                                $parts = explode(' ', $pubKeyStr);
                                if (count($parts) >= 2) {
                                    $rawBlob = base64_decode($parts[1]);
                                    if ($rawBlob) {
                                        $sshStatus['fingerprint_sha256'] = "SHA256:" . rtrim(base64_encode(hash('sha256', $rawBlob, true)), '=');
                                        $sshStatus['fingerprint_md5'] = "MD5:" . implode(':', str_split(md5($rawBlob), 2));
                                    }
                                }
                            }
                        }
                    } catch (Exception $e) {
                    }
                }
                $row['ssh_status'] = $sshStatus;
                unset($row['ssh_key_pem']);

                unset($row['google_service_account_json']);

                $response['success'] = true;
                $response['data'] = $row;
            } else {
                $response['success'] = true;
                $response['data'] = null; // Vazio, formulário em branco
            }
            break;

        case 'get_ibge_cidade':
            $codigo = $_POST['codigo'] ?? $_GET['codigo'] ?? '';
            $nomeCidade = AppHelper::getCidadePorCodigo($codigo);
            if ($nomeCidade) {
                $response['success'] = true;
                $response['cidade'] = $nomeCidade;
            } else {
                $response['success'] = false;
                $response['message'] = "Município não encontrado.";
            }
            break;

        case 'git_ssh_action':
            $gitAction = $_POST['git_action'] ?? 'status'; // status, pull, push
            $commitMsg = trim($_POST['commit_msg'] ?? '');

            $query = "SELECT ssh_host, ssh_port, ssh_user, ssh_workdir, ssh_key_pem FROM ConfiguracoesEmissor LIMIT 1";
            $resConf = DBExecute($link, $query);
            if (!$resConf || mysqli_num_rows($resConf) == 0) {
                $response['success'] = false;
                $response['message'] = "Configurações do emissor não encontradas.";
                break;
            }

            $config = mysqli_fetch_assoc($resConf);
            $sshHost = !empty($config['ssh_host']) ? $config['ssh_host'] : '172.17.0.1';
            $sshPort = !empty($config['ssh_port']) ? (int)$config['ssh_port'] : 22;
            $sshUser = !empty($config['ssh_user']) ? $config['ssh_user'] : 'root';
            $sshWorkdir = !empty($config['ssh_workdir']) ? $config['ssh_workdir'] : '/var/www/html';
            $sshKeyPemEnc = $config['ssh_key_pem'] ?? '';

            if (empty($sshKeyPemEnc)) {
                $response['success'] = false;
                $response['message'] = "Nenhuma chave RSA SSH cadastrada. Cadastre a chave (.pem) na aba Atualizações.";
                break;
            }

            $pemDecrypted = EncryptionHelper::decrypt($sshKeyPemEnc);
            if (empty($pemDecrypted)) {
                $response['success'] = false;
                $response['message'] = "Erro ao descriptografar a chave RSA SSH.";
                break;
            }

            // Monta o comando Git remoto a ser executado na VPS Host
            if ($gitAction === 'status') {
                $gitCmd = "cd " . escapeshellarg($sshWorkdir) . " && git status 2>&1";
            } elseif ($gitAction === 'pull') {
                $gitCmd = "cd " . escapeshellarg($sshWorkdir) . " && git pull 2>&1";
            } elseif ($gitAction === 'push') {
                if (empty($commitMsg)) {
                    $commitMsg = "Atualização automática via Painel Dinovatech";
                }
                $safeMsg = addslashes($commitMsg);
                $gitCmd = "cd " . escapeshellarg($sshWorkdir) . " && git pull 2>&1 && git add . && git commit -m \"$safeMsg\" 2>&1 && git push 2>&1";
            } else {
                $response['success'] = false;
                $response['message'] = "Ação Git inválida.";
                break;
            }

            $pythonScript = __DIR__ . '/py/ssh.py';
            $cmd = "python3 " . escapeshellarg($pythonScript) . " --host " . escapeshellarg($sshHost) . " --port " . (int)$sshPort . " --user " . escapeshellarg($sshUser) . " --cmd " . escapeshellarg($gitCmd);

            $descriptorspec = [
                0 => ["pipe", "r"], // stdin
                1 => ["pipe", "w"], // stdout
                2 => ["pipe", "w"]  // stderr
            ];

            $process = proc_open($cmd, $descriptorspec, $pipes);
            if (!is_resource($process)) {
                $response['success'] = false;
                $response['message'] = "Falha ao executar o script Python SSH.";
                break;
            }

            fwrite($pipes[0], $pemDecrypted);
            fclose($pipes[0]);

            $stdout = stream_get_contents($pipes[1]);
            fclose($pipes[1]);

            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[2]);

            $exitCode = proc_close($process);

            $output = $stdout;
            if (!empty($stderr)) {
                $output .= "\n" . $stderr;
            }

            $response['success'] = ($exitCode === 0);
            $response['output'] = $output ?: 'Nenhuma resposta retornada.';
            $response['exit_code'] = $exitCode;
            break;

        case 'auditar_cadastro_sefaz':
            require_once __DIR__ . '/modules/Fiscal/bootstrap.php';
            try {
                $nfseService = new \Dinovatech\Modules\Fiscal\Services\NfseService($link);
                $auditData = $nfseService->consultarCadastroEAuditarServicos();
                if ($auditData['success']) {
                    $response['success'] = true;
                    $response['message'] = $auditData['message'];
                    $response['data'] = $auditData;
                } else {
                    $response['success'] = false;
                    $response['message'] = $auditData['message'];
                    $response['erros'] = $auditData['erros'] ?? [];
                }
            } catch (\Throwable $e) {
                $response['success'] = false;
                $response['message'] = "Erro ao auditar cadastro na SEFAZ-DF: " . $e->getMessage();
            }
            break;

        case 'fazer_backup':
            // 1. Configurações
            $pathEstrutura = '../estrutura.sql';
            $pathDados = '../dados.sql';
            $pathZip = '../backup_bd.zip';
            $pathGz = '../backup_bd.sql.gz';
            $pathSql = '../backup_bd.sql';

            // 2. Apaga arquivos anteriores se existirem (opcional, mas bom pra garantir limpeza)
            if (file_exists($pathEstrutura))
                unlink($pathEstrutura);
            if (file_exists($pathDados))
                unlink($pathDados);
            if (file_exists($pathZip))
                unlink($pathZip);
            if (file_exists($pathGz))
                unlink($pathGz);
            if (file_exists($pathSql))
                unlink($pathSql);

            $estruturaContent = "";
            $dadosContent = "";

            // 3. Obtém todas as tabelas
            $tables = [];
            $result = DBExecute($link, "SHOW TABLES");
            while ($row = mysqli_fetch_row($result)) {
                $tables[] = $row[0];
            }

            foreach ($tables as $table) {
                // --- ESTRUTURA ---
                $resultCreate = DBExecute($link, "SHOW CREATE TABLE $table");
                $rowCreate = mysqli_fetch_row($resultCreate);
                $estruturaContent .= "\n\n" . $rowCreate[1] . ";\n\n";

                // --- DADOS ---
                $resultSelect = DBExecute($link, "SELECT * FROM $table");
                $numFields = mysqli_num_fields($resultSelect);

                $dadosContent .= "\n\n-- Dumping data for table `$table` --\n";

                while ($row = mysqli_fetch_row($resultSelect)) {
                    $dadosContent .= "INSERT INTO `$table` VALUES(";
                    for ($j = 0; $j < $numFields; $j++) {
                        if ($row[$j] === null) {
                            $dadosContent .= 'NULL';
                        } else {
                            $val = addslashes((string)$row[$j]);
                            $val = str_replace(["\r\n", "\r", "\n"], ["\\r\\n", "\\r", "\\n"], $val);
                            $dadosContent .= '"' . $val . '"';
                        }
                        if ($j < ($numFields - 1)) {
                            $dadosContent .= ',';
                        }
                    }
                    $dadosContent .= ");\n";
                }
            }

            // 4. Salva os arquivos no servidor
            $empresaHeader = AppHelper::getCompanyName();
            $headerTime = "-- Backup do Banco de Dados [$empresaHeader] - Gerado em " . date('Y-m-d H:i:s') . "\n";
            $resEstrutura = file_put_contents($pathEstrutura, $headerTime . $estruturaContent);
            $resDados = file_put_contents($pathDados, $headerTime . $dadosContent);

            // 5. Compactação do arquivo para download (ZIP / GZ / SQL)
            if ($resEstrutura !== false && $resDados !== false) {
                if (class_exists('ZipArchive')) {
                    $zip = new ZipArchive();
                    if ($zip->open($pathZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) === TRUE) {
                        $zip->addFile($pathEstrutura, 'estrutura.sql');
                        $zip->addFile($pathDados, 'dados.sql');
                        $zip->close();
                    }
                } else {
                    $fullContent = $headerTime . "\n-- ESTRUTURA DO BANCO DE DADOS --\n" . $estruturaContent . "\n\n-- DADOS DO BANCO DE DADOS --\n" . $dadosContent;
                    $acceptEncoding = $_SERVER['HTTP_ACCEPT_ENCODING'] ?? '';
                    if (function_exists('gzencode') && strpos($acceptEncoding, 'gzip') !== false) {
                        $gzData = gzencode($fullContent, 9);
                        if ($gzData !== false) {
                            file_put_contents($pathGz, $gzData);
                        } else {
                            file_put_contents($pathSql, $fullContent);
                        }
                    } else {
                        file_put_contents($pathSql, $fullContent);
                    }
                }

                $response['success'] = true;
                $response['message'] = "Backup realizado com sucesso! Baixando arquivo...";
                $response['download_url'] = 'app.php?action=download_backup';
            } else {
                $response['message'] = "Erro ao gravar arquivos de backup no disco. Verifique permissões.";
            }
            break;

        case 'criar_cliente':
            $nome = $_POST['nome'] ?? '';
            $cpf_cnpj = $_POST['cpf_cnpj'] ?? '';
            $telefone = $_POST['telefone'] ?? '';

            // Verificação de Configuração
            $configQuery = "SELECT permitir_cadastro_sem_cpf FROM ConfiguracoesEmissor LIMIT 1";
            $configResult = DBExecute($link, $configQuery);
            $permitirSemCpf = 0;
            if ($configResult && $rowConfig = mysqli_fetch_assoc($configResult)) {
                $permitirSemCpf = $rowConfig['permitir_cadastro_sem_cpf'];
            }
            $email = $_POST['email'] ?? '';

            if (empty($nome) || ($permitirSemCpf == 0 && empty($cpf_cnpj))) {
                $response['message'] = "Nome e CPF/CNPJ são obrigatórios.";
            } else {
                $nome = mysqli_real_escape_string($link, $nome);
                $cpf_cnpj = mysqli_real_escape_string($link, $cpf_cnpj);
                $cpf_cnpj_val = empty($cpf_cnpj) ? "NULL" : "'$cpf_cnpj'";
                $telefone = mysqli_real_escape_string($link, $telefone);
                $email_val = empty($email) ? "NULL" : "'" . mysqli_real_escape_string($link, $email) . "'";
                $data_nascimento = $_POST['data_nascimento'] ?? '';
                $data_nascimento_val = empty($data_nascimento) ? "NULL" : "'" . mysqli_real_escape_string($link, $data_nascimento) . "'";

                // Address - Cliente
                $endereco = mysqli_real_escape_string($link, $_POST['endereco'] ?? '');
                $numero = mysqli_real_escape_string($link, $_POST['numero'] ?? '');
                $complemento = mysqli_real_escape_string($link, $_POST['complemento'] ?? '');
                $bairro = mysqli_real_escape_string($link, $_POST['bairro'] ?? '');
                $cep = mysqli_real_escape_string($link, $_POST['cep'] ?? '');
                $uf = mysqli_real_escape_string($link, $_POST['uf'] ?? '');
                $codigo_municipio = mysqli_real_escape_string($link, $_POST['codigo_municipio'] ?? '');
                $inscricao_municipal = mysqli_real_escape_string($link, $_POST['inscricao_municipal'] ?? '');
                $inscricao_estadual = mysqli_real_escape_string($link, $_POST['inscricao_estadual'] ?? '');

                $query = "INSERT INTO Clientes (nome, cpf_cnpj, telefone, email, endereco, numero, complemento, bairro, cep, uf, codigo_municipio, inscricao_municipal, inscricao_estadual, data_nascimento) 
                          VALUES ('$nome', $cpf_cnpj_val, '$telefone', $email_val, '$endereco', '$numero', '$complemento', '$bairro', '$cep', '$uf', '$codigo_municipio', '$inscricao_municipal', '$inscricao_estadual', $data_nascimento_val)";

                $result = mysqli_query($link, $query);

                if ($result) {
                    $response['success'] = true;
                    $response['message'] = "Cliente cadastrado com sucesso!";
                    $response['id_cliente'] = mysqli_insert_id($link);
                } else {
                    $mysql_error_code = mysqli_errno($link);

                    if ($mysql_error_code == 1062) {
                        if (strpos(mysqli_error($link), 'cpf_cnpj') !== false) {
                            $response['message'] = "Erro: CPF/CNPJ já cadastrado para outro cliente.";
                        } elseif (strpos(mysqli_error($link), 'email') !== false) {
                            $response['message'] = "Erro: E-mail já cadastrado para outro cliente.";
                        } else {
                            $response['message'] = "Erro de duplicidade: " . mysqli_error($link);
                        }
                    } else {
                        $response['message'] = "Erro ao cadastrar cliente: " . mysqli_error($link);
                    }
                }
            }
            break;

        case 'get_cliente_details': // Para carregar dados completos do cliente para edição
            $id_cliente = $_POST['id_cliente'] ?? '';
            if (empty($id_cliente)) {
                $response['message'] = "ID do cliente é obrigatório.";
            } else {
                $id_cliente = mysqli_real_escape_string($link, $id_cliente);
                // Select * to get address fields
                $query = "SELECT * FROM Clientes WHERE id_cliente = '$id_cliente'";
                $result = DBExecute($link, $query);
                if ($result && mysqli_num_rows($result) > 0) {
                    $response['success'] = true;
                    $response['data'] = mysqli_fetch_assoc($result);
                } else {
                    $response['message'] = "Cliente não encontrado.";
                }
            }
            break;

        case 'editar_cliente': // Para editar dados do cliente
            $id_cliente = $_POST['id_cliente'] ?? '';
            $nome = $_POST['nome'] ?? '';
            $cpf_cnpj = $_POST['cpf_cnpj'] ?? '';

            // Verificação de Configuração
            $configQuery = "SELECT permitir_cadastro_sem_cpf FROM ConfiguracoesEmissor LIMIT 1";
            $configResult = DBExecute($link, $configQuery);
            $permitirSemCpf = 0;
            if ($configResult && $rowConfig = mysqli_fetch_assoc($configResult)) {
                $permitirSemCpf = $rowConfig['permitir_cadastro_sem_cpf'];
            }
            $telefone = $_POST['telefone'] ?? '';
            $email = $_POST['email'] ?? '';

            if (empty($id_cliente) || empty($nome) || ($permitirSemCpf == 0 && empty($cpf_cnpj))) {
                $response['message'] = "ID do cliente, Nome e CPF/CNPJ são obrigatórios para edição.";
            } else {
                $id_cliente = mysqli_real_escape_string($link, $id_cliente);
                $nome = mysqli_real_escape_string($link, $nome);
                $cpf_cnpj = mysqli_real_escape_string($link, $cpf_cnpj);
                $cpf_cnpj_val = empty($cpf_cnpj) ? "NULL" : "'$cpf_cnpj'";
                $telefone = mysqli_real_escape_string($link, $telefone);
                $email_val = empty($email) ? "NULL" : "'" . mysqli_real_escape_string($link, $email) . "'";
                $data_nascimento = $_POST['data_nascimento'] ?? '';
                $data_nascimento_val = empty($data_nascimento) ? "NULL" : "'" . mysqli_real_escape_string($link, $data_nascimento) . "'";

                // Address - Cliente Edit
                $endereco = mysqli_real_escape_string($link, $_POST['endereco'] ?? '');
                $numero = mysqli_real_escape_string($link, $_POST['numero'] ?? '');
                $complemento = mysqli_real_escape_string($link, $_POST['complemento'] ?? '');
                $bairro = mysqli_real_escape_string($link, $_POST['bairro'] ?? '');
                $cep = mysqli_real_escape_string($link, $_POST['cep'] ?? '');
                $uf = mysqli_real_escape_string($link, $_POST['uf'] ?? '');
                $codigo_municipio = mysqli_real_escape_string($link, $_POST['codigo_municipio'] ?? '');
                $inscricao_municipal = mysqli_real_escape_string($link, $_POST['inscricao_municipal'] ?? '');
                $inscricao_estadual = mysqli_real_escape_string($link, $_POST['inscricao_estadual'] ?? '');

                $query = "UPDATE Clientes SET nome='$nome', cpf_cnpj=$cpf_cnpj_val, telefone='$telefone', email=$email_val,
                          endereco='$endereco', numero='$numero', complemento='$complemento', bairro='$bairro', cep='$cep', uf='$uf', codigo_municipio='$codigo_municipio',
                          inscricao_municipal='$inscricao_municipal', inscricao_estadual='$inscricao_estadual', data_nascimento=$data_nascimento_val
                          WHERE id_cliente='$id_cliente'";
                $result = DBExecute($link, $query);

                if ($result) {
                    $response['success'] = true;
                    $response['message'] = "Cliente atualizado com sucesso!";
                } else {
                    $mysql_error_code = mysqli_errno($link);
                    if ($mysql_error_code == 1062) {
                        if (strpos(mysqli_error($link), 'cpf_cnpj') !== false) {
                            $response['message'] = "Erro: CPF/CNPJ já cadastrado para outro cliente.";
                        } elseif (strpos(mysqli_error($link), 'email') !== false) {
                            $response['message'] = "Erro: E-mail já cadastrado para outro cliente.";
                        } else {
                            $response['message'] = "Erro de duplicidade ao atualizar cliente: " . mysqli_error($link);
                        }
                    } else {
                        $response['message'] = "Erro ao atualizar cliente: " . mysqli_error($link);
                    }
                }
            }
            break;

        case 'criar_servico':
            $nome_servico = $_POST['nome_servico'] ?? '';
            $valor_sugerido = $_POST['valor_sugerido'] ?? '';

            if (empty($nome_servico) || !is_numeric($valor_sugerido) || $valor_sugerido <= 0) {
                $response['message'] = "Nome do serviço e valor sugerido válidos são obrigatórios.";
            } else {
                $nome_servico = mysqli_real_escape_string($link, $nome_servico);
                $valor_sugerido = mysqli_real_escape_string($link, $valor_sugerido);
                $ativo = isset($_POST['ativo']) ? ((int)$_POST['ativo'] == 1 ? 1 : 0) : 1;

                // Novos Campos Fiscais e Módulos
                $item_lista_servico = mysqli_real_escape_string($link, $_POST['item_lista_servico'] ?? $_POST['codigo_servico_lc116'] ?? '');
                $rawTribNac = preg_replace('/\D/', '', $_POST['codigo_tributacao_nacional'] ?? '');
                $codigo_tributacao_nacional = !empty($rawTribNac) ? str_pad($rawTribNac, 6, '0', STR_PAD_LEFT) : '';
                
                $codigo_cnae = mysqli_real_escape_string($link, $_POST['codigo_cnae'] ?? '');
                $codigo_tributacao_municipio = mysqli_real_escape_string($link, $_POST['codigo_tributacao_municipio'] ?? '');
                
                $rawNbs = preg_replace('/\D/', '', $_POST['codigo_nbs'] ?? '');
                $codigo_nbs = !empty($rawNbs) ? str_pad($rawNbs, 9, '0', STR_PAD_LEFT) : '';
                
                $aliquota_iss = mysqli_real_escape_string($link, $_POST['aliquota_iss'] ?? '0.00');
                $tributacao_issqn = (int)($_POST['tributacao_issqn'] ?? 1);
                $iss_retido = (isset($_POST['iss_retido']) && $_POST['iss_retido'] == '1') ? 1 : 0;
                
                $cst_ibs_cbs = trim($_POST['cst_ibs_cbs'] ?? '000');
                $classificacao_trib_ibs_cbs = trim($_POST['classificacao_trib_ibs_cbs'] ?? '000001');
                $indicador_operacao = trim($_POST['indicador_operacao'] ?? '100301');

                // Autocorrelação de segurança se os parâmetros forem vazios ou genéricos
                if (!empty($codigo_tributacao_nacional)) {
                    $correlacaoSugerida = FiscalCatalogHelper::getCorrelacaoReforma($codigo_tributacao_nacional, $codigo_nbs, $link);
                    if (empty($codigo_nbs) && !empty($correlacaoSugerida['codigo_nbs'])) {
                        $codigo_nbs = $correlacaoSugerida['codigo_nbs'];
                    }
                    if ($classificacao_trib_ibs_cbs === '000000' || empty($classificacao_trib_ibs_cbs)) {
                        $classificacao_trib_ibs_cbs = $correlacaoSugerida['classificacao_trib_ibs_cbs'];
                    }
                    if ($indicador_operacao === '050101' || empty($indicador_operacao)) {
                        $indicador_operacao = $correlacaoSugerida['indicador_operacao'];
                    }
                }

                $codigo_tributacao_nacional = mysqli_real_escape_string($link, $codigo_tributacao_nacional);
                $codigo_nbs = mysqli_real_escape_string($link, $codigo_nbs);
                $cst_ibs_cbs = mysqli_real_escape_string($link, str_pad(preg_replace('/\D/', '', $cst_ibs_cbs), 3, '0', STR_PAD_LEFT));
                $classificacao_trib_ibs_cbs = mysqli_real_escape_string($link, str_pad(preg_replace('/\D/', '', $classificacao_trib_ibs_cbs), 6, '0', STR_PAD_LEFT));
                $indicador_operacao = mysqli_real_escape_string($link, str_pad(preg_replace('/\D/', '', $indicador_operacao), 6, '0', STR_PAD_LEFT));

                $descricao_nfse_padrao = mysqli_real_escape_string($link, $_POST['descricao_nfse_padrao'] ?? '');
                $descricao_fiscal = mysqli_real_escape_string($link, $_POST['descricao_fiscal'] ?? '');
                
                // Módulos e Banho e Tosa
                $disponivel_clinica = (AppHelper::isVetMode() && isset($_POST['disponivel_clinica'])) ? 1 : 0;
                $disponivel_banho = (AppHelper::isVetMode() && isset($_POST['disponivel_banho'])) ? 1 : 0;
                $duracao_minutos = (int) ($_POST['duracao_minutos'] ?? 30);
                if ($duracao_minutos <= 0) $duracao_minutos = 30;
                $defaultIconServ = AppHelper::isVetMode() ? 'pets' : 'build';
                $icone_servico = mysqli_real_escape_string($link, !empty($_POST['icone_servico']) ? $_POST['icone_servico'] : $defaultIconServ);
                $imagem_url = mysqli_real_escape_string($link, $_POST['imagem_url'] ?? '');

                // Suporte a SaaS Multi-Tenant K3s
                $tipo_servico = (isset($_POST['tipo_servico']) && $_POST['tipo_servico'] === 'SAAS_INSTANCE') ? 'SAAS_INSTANCE' : 'PADRAO';
                $saas_default_image = mysqli_real_escape_string($link, !empty($_POST['saas_default_image']) ? trim($_POST['saas_default_image']) : 'dinovatech:latest');
                $saas_default_readiness_path = mysqli_real_escape_string($link, !empty($_POST['saas_default_readiness_path']) ? '/' . ltrim(trim($_POST['saas_default_readiness_path']), '/') : '/dinovatech/login.php');
                $saas_default_memory = mysqli_real_escape_string($link, !empty($_POST['saas_default_memory']) ? trim($_POST['saas_default_memory']) : '128Mi');
                $saas_default_cpu = mysqli_real_escape_string($link, !empty($_POST['saas_default_cpu']) ? trim($_POST['saas_default_cpu']) : '250m');

                $query = "INSERT INTO Servicos 
                          (nome_servico, valor_sugerido, ativo, item_lista_servico, codigo_tributacao_nacional, codigo_cnae, codigo_tributacao_municipio, codigo_nbs, aliquota_iss, tributacao_issqn, iss_retido, cst_ibs_cbs, classificacao_trib_ibs_cbs, indicador_operacao, descricao_nfse_padrao, descricao_fiscal, disponivel_clinica, disponivel_banho, duracao_minutos, icone_servico, imagem_url, tipo_servico, saas_default_image, saas_default_readiness_path, saas_default_memory, saas_default_cpu) 
                          VALUES 
                          ('$nome_servico', '$valor_sugerido', '$ativo', '$item_lista_servico', '$codigo_tributacao_nacional', '$codigo_cnae', '$codigo_tributacao_municipio', '$codigo_nbs', '$aliquota_iss', '$tributacao_issqn', '$iss_retido', '$cst_ibs_cbs', '$classificacao_trib_ibs_cbs', '$indicador_operacao', '$descricao_nfse_padrao', '$descricao_fiscal', '$disponivel_clinica', '$disponivel_banho', '$duracao_minutos', '$icone_servico', '$imagem_url', '$tipo_servico', '$saas_default_image', '$saas_default_readiness_path', '$saas_default_memory', '$saas_default_cpu')";

                $result = DBExecute($link, $query);

                if ($result) {
                    $response['success'] = true;
                    $response['message'] = "Serviço cadastrado com sucesso!";
                    $response['id_servico'] = mysqli_insert_id($link);
                } else {
                    $response['message'] = "Erro ao cadastrar serviço: " . mysqli_error($link);
                }
            }
            break;

        case 'get_servico_details': // Para carregar dados completos do serviço para edição
            $id_servico = $_POST['id_servico'] ?? '';
            if (empty($id_servico)) {
                $response['message'] = "ID do serviço é obrigatório.";
            } else {
                $id_servico = mysqli_real_escape_string($link, $id_servico);
                $query = "SELECT * FROM Servicos WHERE id_servico = '$id_servico'";
                $result = DBExecute($link, $query);
                if ($result && mysqli_num_rows($result) > 0) {
                    $response['success'] = true;
                    $response['data'] = mysqli_fetch_assoc($result);
                } else {
                    $response['message'] = "Serviço não encontrado.";
                }
            }
            break;

        case 'editar_servico': // Para editar dados do serviço
            $id_servico = $_POST['id_servico'] ?? '';
            $nome_servico = $_POST['nome_servico'] ?? '';
            $valor_sugerido = $_POST['valor_sugerido'] ?? '';

            if (empty($id_servico) || empty($nome_servico) || !is_numeric($valor_sugerido) || $valor_sugerido <= 0) {
                $response['message'] = "Dados inválidos para edição do serviço.";
            } else {
                $id_servico = mysqli_real_escape_string($link, $id_servico);
                $nome_servico = mysqli_real_escape_string($link, $nome_servico);
                $valor_sugerido = mysqli_real_escape_string($link, $valor_sugerido);
                $ativo = isset($_POST['ativo']) ? ((int)$_POST['ativo'] == 1 ? 1 : 0) : 1;

                // Se estiver tentando desativar (ativo = 0), valida se há contratos vigentes
                if ($ativo == 0) {
                    $hoje = date('Y-m-d');
                    $qContratos = "SELECT R.id_recorrencia, C.nome AS nome_cliente 
                                   FROM Recorrencias R 
                                   JOIN Clientes C ON R.id_cliente = C.id_cliente 
                                   WHERE R.id_servico = '$id_servico' 
                                     AND (R.data_fim_cobranca IS NULL OR R.data_fim_cobranca >= '$hoje')";
                    $rContratos = DBExecute($link, $qContratos);
                    if ($rContratos && mysqli_num_rows($rContratos) > 0) {
                        $listaNomes = [];
                        while ($rowCt = mysqli_fetch_assoc($rContratos)) {
                            $listaNomes[] = $rowCt['nome_cliente'];
                        }
                        $qtdCt = count($listaNomes);
                        $exemplos = implode(', ', array_slice(array_unique($listaNomes), 0, 3));
                        if ($qtdCt > 3) $exemplos .= '...';

                        $response['success'] = false;
                        $response['message'] = "Não é possível desativar este serviço: ele pertence a $qtdCt contrato(s) em vigência (Clientes: $exemplos). Finalize os contratos antes de desativar.";
                        break;
                    }
                }

                // Novos Campos Fiscais
                $item_lista_servico = mysqli_real_escape_string($link, $_POST['item_lista_servico'] ?? $_POST['codigo_servico_lc116'] ?? '');
                $rawTribNac = preg_replace('/\D/', '', $_POST['codigo_tributacao_nacional'] ?? '');
                $codigo_tributacao_nacional = !empty($rawTribNac) ? str_pad($rawTribNac, 6, '0', STR_PAD_LEFT) : '';
                
                $codigo_cnae = mysqli_real_escape_string($link, $_POST['codigo_cnae'] ?? '');
                $codigo_tributacao_municipio = mysqli_real_escape_string($link, $_POST['codigo_tributacao_municipio'] ?? '');
                
                $rawNbs = preg_replace('/\D/', '', $_POST['codigo_nbs'] ?? '');
                $codigo_nbs = !empty($rawNbs) ? str_pad($rawNbs, 9, '0', STR_PAD_LEFT) : '';
                
                $aliquota_iss = mysqli_real_escape_string($link, $_POST['aliquota_iss'] ?? '0.00');
                $tributacao_issqn = (int)($_POST['tributacao_issqn'] ?? 1);
                $iss_retido = (isset($_POST['iss_retido']) && $_POST['iss_retido'] == '1') ? 1 : 0;
                
                $cst_ibs_cbs = trim($_POST['cst_ibs_cbs'] ?? '000');
                $classificacao_trib_ibs_cbs = trim($_POST['classificacao_trib_ibs_cbs'] ?? '000001');
                $indicador_operacao = trim($_POST['indicador_operacao'] ?? '100301');

                // Autocorrelação de segurança se os parâmetros forem vazios ou genéricos
                if (!empty($codigo_tributacao_nacional)) {
                    $correlacaoSugerida = FiscalCatalogHelper::getCorrelacaoReforma($codigo_tributacao_nacional, $codigo_nbs, $link);
                    if (empty($codigo_nbs) && !empty($correlacaoSugerida['codigo_nbs'])) {
                        $codigo_nbs = $correlacaoSugerida['codigo_nbs'];
                    }
                    if ($classificacao_trib_ibs_cbs === '000000' || empty($classificacao_trib_ibs_cbs)) {
                        $classificacao_trib_ibs_cbs = $correlacaoSugerida['classificacao_trib_ibs_cbs'];
                    }
                    if ($indicador_operacao === '050101' || empty($indicador_operacao)) {
                        $indicador_operacao = $correlacaoSugerida['indicador_operacao'];
                    }
                }

                $codigo_tributacao_nacional = mysqli_real_escape_string($link, $codigo_tributacao_nacional);
                $codigo_nbs = mysqli_real_escape_string($link, $codigo_nbs);
                $cst_ibs_cbs = mysqli_real_escape_string($link, str_pad(preg_replace('/\D/', '', $cst_ibs_cbs), 3, '0', STR_PAD_LEFT));
                $classificacao_trib_ibs_cbs = mysqli_real_escape_string($link, str_pad(preg_replace('/\D/', '', $classificacao_trib_ibs_cbs), 6, '0', STR_PAD_LEFT));
                $indicador_operacao = mysqli_real_escape_string($link, str_pad(preg_replace('/\D/', '', $indicador_operacao), 6, '0', STR_PAD_LEFT));

                $descricao_nfse_padrao = mysqli_real_escape_string($link, $_POST['descricao_nfse_padrao'] ?? '');
                $descricao_fiscal = mysqli_real_escape_string($link, $_POST['descricao_fiscal'] ?? '');

                // Módulos e Banho e Tosa
                $disponivel_clinica = (AppHelper::isVetMode() && isset($_POST['disponivel_clinica'])) ? 1 : 0;
                $disponivel_banho = (AppHelper::isVetMode() && isset($_POST['disponivel_banho'])) ? 1 : 0;
                $duracao_minutos = (int) ($_POST['duracao_minutos'] ?? 30);
                if ($duracao_minutos <= 0) $duracao_minutos = 30;
                $defaultIconServ = AppHelper::isVetMode() ? 'pets' : 'build';
                $icone_servico = mysqli_real_escape_string($link, !empty($_POST['icone_servico']) ? $_POST['icone_servico'] : $defaultIconServ);
                $imagem_url = mysqli_real_escape_string($link, $_POST['imagem_url'] ?? '');

                // Suporte a SaaS Multi-Tenant K3s
                $tipo_servico = (isset($_POST['tipo_servico']) && $_POST['tipo_servico'] === 'SAAS_INSTANCE') ? 'SAAS_INSTANCE' : 'PADRAO';
                $saas_default_image = mysqli_real_escape_string($link, !empty($_POST['saas_default_image']) ? trim($_POST['saas_default_image']) : 'dinovatech:latest');
                $saas_default_readiness_path = mysqli_real_escape_string($link, !empty($_POST['saas_default_readiness_path']) ? '/' . ltrim(trim($_POST['saas_default_readiness_path']), '/') : '/dinovatech/login.php');
                $saas_default_memory = mysqli_real_escape_string($link, !empty($_POST['saas_default_memory']) ? trim($_POST['saas_default_memory']) : '128Mi');
                $saas_default_cpu = mysqli_real_escape_string($link, !empty($_POST['saas_default_cpu']) ? trim($_POST['saas_default_cpu']) : '250m');

                $query = "UPDATE Servicos SET 
                            nome_servico = '$nome_servico', 
                            valor_sugerido = '$valor_sugerido',
                            ativo = '$ativo',
                            item_lista_servico = '$item_lista_servico',
                            codigo_tributacao_nacional = '$codigo_tributacao_nacional',
                            codigo_cnae = '$codigo_cnae',
                            codigo_tributacao_municipio = '$codigo_tributacao_municipio',
                            codigo_nbs = '$codigo_nbs',
                            aliquota_iss = '$aliquota_iss',
                            tributacao_issqn = '$tributacao_issqn',
                            iss_retido = '$iss_retido',
                            cst_ibs_cbs = '$cst_ibs_cbs',
                            classificacao_trib_ibs_cbs = '$classificacao_trib_ibs_cbs',
                            indicador_operacao = '$indicador_operacao',
                            descricao_nfse_padrao = '$descricao_nfse_padrao',
                            descricao_fiscal = '$descricao_fiscal',
                            disponivel_clinica = '$disponivel_clinica',
                            disponivel_banho = '$disponivel_banho',
                            duracao_minutos = '$duracao_minutos',
                            icone_servico = '$icone_servico',
                            imagem_url = '$imagem_url',
                            tipo_servico = '$tipo_servico',
                            saas_default_image = '$saas_default_image',
                            saas_default_readiness_path = '$saas_default_readiness_path',
                            saas_default_memory = '$saas_default_memory',
                            saas_default_cpu = '$saas_default_cpu'
                          WHERE id_servico = '$id_servico'";
                $result = DBExecute($link, $query);

                if ($result) {
                    $response['success'] = true;
                    $response['message'] = "Serviço atualizado com sucesso!";
                } else {
                    $response['message'] = "Erro ao atualizar serviço: " . mysqli_error($link);
                }
            }
            break;

        case 'alterar_status_servico':
        case 'toggle_status_servico':
            $id_servico = $_POST['id_servico'] ?? '';
            $novo_status = isset($_POST['ativo']) ? (int)$_POST['ativo'] : null;

            if (empty($id_servico)) {
                $response['message'] = "ID do serviço é obrigatório.";
            } else {
                $id_servico = mysqli_real_escape_string($link, $id_servico);

                // Se não passou o novo_status explicitamente, inverte o status atual
                if ($novo_status === null) {
                    $qAtual = "SELECT ativo FROM Servicos WHERE id_servico = '$id_servico'";
                    $rAtual = DBExecute($link, $qAtual);
                    if ($rAtual && $rowAtual = mysqli_fetch_assoc($rAtual)) {
                        $novo_status = ($rowAtual['ativo'] == 1) ? 0 : 1;
                    } else {
                        $novo_status = 0;
                    }
                }

                // Se estiver desativando (novo_status = 0), valida se pertence a contrato em vigência
                if ($novo_status == 0) {
                    $hoje = date('Y-m-d');
                    $qContratos = "SELECT R.id_recorrencia, C.nome AS nome_cliente, R.data_inicio_cobranca, R.data_fim_cobranca 
                                   FROM Recorrencias R 
                                   JOIN Clientes C ON R.id_cliente = C.id_cliente 
                                   WHERE R.id_servico = '$id_servico' 
                                     AND (R.data_fim_cobranca IS NULL OR R.data_fim_cobranca >= '$hoje')";
                    $rContratos = DBExecute($link, $qContratos);

                    if ($rContratos && mysqli_num_rows($rContratos) > 0) {
                        $listaNomes = [];
                        while ($rowCt = mysqli_fetch_assoc($rContratos)) {
                            $listaNomes[] = $rowCt['nome_cliente'];
                        }
                        $qtdCt = count($listaNomes);
                        $exemplos = implode(', ', array_slice(array_unique($listaNomes), 0, 3));
                        if ($qtdCt > 3) $exemplos .= '...';

                        $response['success'] = false;
                        $response['message'] = "Não é possível desativar este serviço: ele pertence a $qtdCt contrato(s) em vigência (Clientes: $exemplos). Finalize ou altere os contratos antes de desativar.";
                        break;
                    }
                }

                $query = "UPDATE Servicos SET ativo = '$novo_status' WHERE id_servico = '$id_servico'";
                $result = DBExecute($link, $query);

                if ($result) {
                    $response['success'] = true;
                    $response['novo_status'] = $novo_status;
                    $response['message'] = ($novo_status == 1) ? "Serviço reativado com sucesso!" : "Serviço desativado com sucesso!";
                } else {
                    $response['message'] = "Erro ao alterar status do serviço: " . mysqli_error($link);
                }
            }
            break;

        case 'criar_fatura':
            $id_cliente = $_POST['id_cliente'] ?? '';
            $data_emissao = $_POST['data_emissao'] ?? date('Y-m-d');
            $data_vencimento = $_POST['data_vencimento'] ?? '';

            if (empty($id_cliente) || empty($data_vencimento)) {
                $response['message'] = "Selecione um cliente e uma data de vencimento.";
            } else {
                $id_cliente = mysqli_real_escape_string($link, $id_cliente);
                $data_emissao = mysqli_real_escape_string($link, $data_emissao);
                $data_vencimento = mysqli_real_escape_string($link, $data_vencimento);

                // Novos Campos
                $desconto_valor = mysqli_real_escape_string($link, $_POST['desconto_valor'] ?? '0.00');
                $desconto_tipo = mysqli_real_escape_string($link, $_POST['desconto_tipo'] ?? 'percentual');
                $permitir_pagamento_parcial = isset($_POST['permitir_pagamento_parcial']) ? '1' : '0';

                $query = "INSERT INTO Faturas (id_cliente, data_emissao, data_vencimento, status, desconto_valor, desconto_tipo, permitir_pagamento_parcial) 
                          VALUES ('$id_cliente', '$data_emissao', '$data_vencimento', 'Em Aberto', '$desconto_valor', '$desconto_tipo', '$permitir_pagamento_parcial')";

                $result = DBExecute($link, $query);

                if ($result) {
                    $new_fatura_id = mysqli_insert_id($link);

                    $response['success'] = true;
                    $response['message'] = "Fatura criada com sucesso!";
                    $response['id_fatura'] = $new_fatura_id;
                } else {
                    $response['message'] = "Erro ao criar fatura: " . mysqli_error($link);
                }
            }
            break;

        case 'adicionar_item_fatura':
            $id_fatura = $_POST['id_fatura'] ?? '';
            $id_servico = $_POST['id_servico'] ?? ''; // Agora vem do campo hidden do autocomplete
            $quantidade = $_POST['quantidade'] ?? '';
            $valor_unitario = $_POST['valor_unitario'] ?? '';
            $tag = $_POST['tag'] ?? NULL; // Novo campo tag

            if (empty($id_fatura) || empty($id_servico) || !is_numeric($quantidade) || $quantidade <= 0 || !is_numeric($valor_unitario) || $valor_unitario <= 0) {
                $response['message'] = "Preencha todos os campos do item corretamente.";
            } else {
                $id_fatura = mysqli_real_escape_string($link, $id_fatura);
                $id_servico = mysqli_real_escape_string($link, $id_servico);
                $quantidade = mysqli_real_escape_string($link, $quantidade);
                $valor_unitario = mysqli_real_escape_string($link, $valor_unitario);
                $tag = $tag ? mysqli_real_escape_string($link, $tag) : NULL; // Escapa a tag ou mantém NULL

                $query_insert_item = "INSERT INTO ItensFatura (id_fatura, id_servico, quantidade, valor_unitario, tag) 
                                      VALUES ('$id_fatura', '$id_servico', '$quantidade', '$valor_unitario', " . ($tag ? "'$tag'" : "NULL") . ")";

                $result_insert_item = DBExecute($link, $query_insert_item);

                if ($result_insert_item) {
                    // Atualiza o valor total da fatura (recalculando)
                    $query_update_total = "UPDATE Faturas
                                           SET valor_total_fatura = (SELECT COALESCE(SUM(quantidade * valor_unitario), 0) FROM ItensFatura WHERE id_fatura = '$id_fatura')
                                           WHERE id_fatura = '$id_fatura'";
                    DBExecute($link, $query_update_total);

                    $response['success'] = true;
                    $response['message'] = "Item adicionado com sucesso e fatura atualizada!";
                } else {
                    $response['message'] = "Erro ao adicionar item à fatura: " . mysqli_error($link);
                }
            }
            break;

        case 'editar_item_fatura':
            $id_item_fatura = $_POST['id_item_fatura'] ?? '';
            $id_fatura = $_POST['id_fatura'] ?? '';
            $quantidade = $_POST['quantidade'] ?? '';
            $valor_unitario = $_POST['valor_unitario'] ?? '';
            $tag = $_POST['tag'] ?? NULL; // Novo campo tag

            if (empty($id_item_fatura) || empty($id_fatura) || !is_numeric($quantidade) || $quantidade <= 0 || !is_numeric($valor_unitario) || $valor_unitario <= 0) {
                $response['message'] = "Dados inválidos para edição do item.";
            } else {
                $id_item_fatura = mysqli_real_escape_string($link, $id_item_fatura);
                $id_fatura = mysqli_real_escape_string($link, $id_fatura);
                $quantidade = mysqli_real_escape_string($link, $quantidade);
                $valor_unitario = mysqli_real_escape_string($link, $valor_unitario);
                $tag = $tag ? mysqli_real_escape_string($link, $tag) : NULL;

                $query_update_item = "UPDATE ItensFatura
                                      SET quantidade = '$quantidade', valor_unitario = '$valor_unitario', tag = " . ($tag ? "'$tag'" : "NULL") . "
                                      WHERE id_item_fatura = '$id_item_fatura'";

                $result_update_item = DBExecute($link, $query_update_item);

                if ($result_update_item) {
                    // Recalcula o valor total da fatura após a edição do item
                    $query_update_total = "UPDATE Faturas
                                           SET valor_total_fatura = (SELECT COALESCE(SUM(quantidade * valor_unitario), 0) FROM ItensFatura WHERE id_fatura = '$id_fatura')
                                           WHERE id_fatura = '$id_fatura'";
                    DBExecute($link, $query_update_total);

                    $response['success'] = true;
                    $response['message'] = "Item da fatura atualizado com sucesso!";
                } else {
                    $response['message'] = "Erro ao atualizar item da fatura: " . mysqli_error($link);
                }
            }
            break;

        case 'remover_item_fatura':
            $id_item_fatura = $_POST['id_item_fatura'] ?? '';
            $id_fatura = $_POST['id_fatura'] ?? '';

            if (empty($id_item_fatura) || empty($id_fatura)) {
                $response['message'] = "ID do item da fatura ou ID da fatura inválido para remoção.";
            } else {
                $id_item_fatura = mysqli_real_escape_string($link, $id_item_fatura);
                $id_fatura = mysqli_real_escape_string($link, $id_fatura);

                // OBTÉM id_recorrencia DO ITEM ANTES DE DELETAR
                $query_get_recorrencia_id = "SELECT id_recorrencia FROM ItensFatura WHERE id_item_fatura = '$id_item_fatura'";
                $result_get_recorrencia_id = DBExecute($link, $query_get_recorrencia_id);
                $recorrencia_id_do_item = null;
                if ($result_get_recorrencia_id && mysqli_num_rows($result_get_recorrencia_id) > 0) {
                    $row = mysqli_fetch_assoc($result_get_recorrencia_id);
                    $recorrencia_id_do_item = $row['id_recorrencia'];
                }

                $query_delete_item = "DELETE FROM ItensFatura WHERE id_item_fatura = '$id_item_fatura'";

                $result_delete_item = DBExecute($link, $query_delete_item);

                if ($result_delete_item) {
                    // Recalcula o valor total da fatura após a remoção do item
                    $query_update_total = "UPDATE Faturas
                                           SET valor_total_fatura = (SELECT COALESCE(SUM(quantidade * valor_unitario), 0)
                                                                    FROM ItensFatura
                                                                    WHERE id_fatura = '$id_fatura')
                                           WHERE id_fatura = '$id_fatura'";
                    DBExecute($link, $query_update_total);

                    // SE O ITEM REMOVIDO ERA DE UMA RECORRÊNCIA, ZERA ultima_fatura_gerada_mes_ano
                    if ($recorrencia_id_do_item) {
                        $query_reset_recorrencia_flag = "UPDATE Recorrencias SET ultima_fatura_gerada_mes_ano = NULL WHERE id_recorrencia = '$recorrencia_id_do_item'";
                        DBExecute($link, $query_reset_recorrencia_flag);
                    }


                    $response['success'] = true;
                    $response['message'] = "Item da fatura removido com sucesso!";
                } else {
                    $response['message'] = "Erro ao remover item da fatura: " . mysqli_error($link);
                }
            }
            break;

        case 'buscar_clientes':
            $termo = $_POST['termo'] ?? '';
            $clientes = [];
            $termo = mysqli_real_escape_string($link, $termo);

            $query = "SELECT id_cliente, nome, cpf_cnpj FROM Clientes WHERE nome LIKE '%$termo%' OR cpf_cnpj LIKE '%$termo%' LIMIT 10";
            $result = DBExecute($link, $query);

            if ($result) {
                while ($row = mysqli_fetch_assoc($result)) {
                    $clientes[] = $row;
                }
                $response['success'] = true;
                $response['data'] = $clientes;
            } else {
                $response['message'] = "Erro ao buscar clientes: " . mysqli_error($link);
            }
            break;

        case 'buscar_servicos': // Para autocomplete de serviços
            $termo = $_POST['termo'] ?? '';
            $servicos = [];
            $termo = mysqli_real_escape_string($link, $termo);

            $query = "SELECT id_servico, nome_servico, valor_sugerido, COALESCE(ativo, 1) as ativo FROM Servicos WHERE (ativo = 1 OR ativo IS NULL) AND nome_servico LIKE '%$termo%' LIMIT 10";
            $result = DBExecute($link, $query);

            if ($result) {
                while ($row = mysqli_fetch_assoc($result)) {
                    $servicos[] = $row;
                }
                $response['success'] = true;
                $response['data'] = $servicos;
            } else {
                $response['message'] = "Erro ao buscar serviços: " . mysqli_error($link);
            }
            break;

        case 'buscar_faturas_cliente':
            $id_cliente = $_POST['id_cliente'] ?? '';
            $faturas = [];

            if (empty($id_cliente)) {
                $response['message'] = "ID do cliente é obrigatório para buscar faturas.";
            } else {
                $id_cliente = mysqli_real_escape_string($link, $id_cliente);

                // Inclui o total pago para cada fatura
                $query = "SELECT F.id_fatura, F.data_emissao, F.data_vencimento, F.valor_total_fatura, F.status,
                                 COALESCE(SUM(P.valor_pago), 0) AS total_pago_fatura
                          FROM Faturas F
                          LEFT JOIN Pagamentos P ON F.id_fatura = P.id_fatura AND P.status_pagamento = 'Confirmado'
                          WHERE F.id_cliente = '$id_cliente'
                          GROUP BY F.id_fatura
                          ORDER BY F.data_emissao DESC";
                $result = DBExecute($link, $query);

                if ($result) {
                    while ($row = mysqli_fetch_assoc($result)) {
                        $faturas[] = $row;
                    }
                    $response['success'] = true;
                    $response['data'] = $faturas;
                } else {
                    $response['message'] = "Erro ao buscar faturas do cliente: " . mysqli_error($link);
                }
            }
            break;

        case 'get_servicos': // Retorna serviços (com suporte a filtro apenas_ativos)
            $servicos = [];
            $apenas_ativos = (isset($_POST['apenas_ativos']) && $_POST['apenas_ativos'] == '1') || (isset($_GET['apenas_ativos']) && $_GET['apenas_ativos'] == '1');
            $where_ativo = $apenas_ativos ? "WHERE (ativo = 1 OR ativo IS NULL)" : "";
            $query = "SELECT id_servico, nome_servico, valor_sugerido, COALESCE(ativo, 1) as ativo FROM Servicos $where_ativo ORDER BY nome_servico ASC";
            $result = DBExecute($link, $query);
            if ($result) {
                while ($row = mysqli_fetch_assoc($result)) {
                    $servicos[] = $row;
                }
                $response['success'] = true;
                $response['data'] = $servicos;
            } else {
                $response['message'] = "Erro ao carregar serviços: " . mysqli_error($link);
            }
            break;

        case 'get_fatura_detalhes':
            $id_fatura = $_POST['id_fatura'] ?? '';
            // Novo: verifica se a requisição vem da área do cliente
            $is_client_view = isset($_POST['visao_cliente']) && $_POST['visao_cliente'] === 'true';

            $fatura_detalhes = null;
            $itens_fatura = [];
            $pagamentos_fatura = [];

            if (empty($id_fatura)) {
                $response['message'] = "ID da fatura é obrigatório.";
            } else {
                $id_fatura_escaped = mysqli_real_escape_string($link, $id_fatura);

                // A query da fatura principal ADICIONADA com os novos campos
                $query_fatura = "SELECT F.id_fatura, C.nome AS nome_cliente, F.data_emissao, F.data_vencimento, F.valor_total_fatura, F.status, F.desconto_valor, F.desconto_tipo, F.permitir_pagamento_parcial
									 FROM Faturas F
									 JOIN Clientes C ON F.id_cliente = C.id_cliente
									 WHERE F.id_fatura = '$id_fatura_escaped'";
                $result_fatura = DBExecute($link, $query_fatura);

                if ($result_fatura && mysqli_num_rows($result_fatura) > 0) {
                    $fatura_detalhes = mysqli_fetch_assoc($result_fatura);

                    // A query dos itens não muda
                    $query_itens = "SELECT IFI.id_item_fatura, S.nome_servico, IFI.quantidade, IFI.valor_unitario, IFI.tag, IFI.id_recorrencia
										FROM ItensFatura IFI
										JOIN Servicos S ON IFI.id_servico = S.id_servico
										WHERE IFI.id_fatura = '$id_fatura_escaped'";
                    $result_itens = DBExecute($link, $query_itens);
                    if ($result_itens) {
                        while ($row_item = mysqli_fetch_assoc($result_itens)) {
                            $itens_fatura[] = $row_item;
                        }
                    }

                    // ** LÓGICA CONDICIONAL PARA PAGAMENTOS **
                    // Monta a query base
                    $query_pagamentos = "SELECT id_pagamento, valor_pago, data_pagamento, status_pagamento, observacao
											 FROM Pagamentos
											 WHERE id_fatura = '$id_fatura_escaped'";

                    // Se for a visão do cliente, adiciona o filtro de status
                    if ($is_client_view) {
                        $query_pagamentos .= " AND status_pagamento = 'Confirmado'";
                    }

                    $query_pagamentos .= " ORDER BY data_pagamento DESC";

                    $result_pagamentos = DBExecute($link, $query_pagamentos);
                    if ($result_pagamentos) {
                        while ($row_pagamento = mysqli_fetch_assoc($result_pagamentos)) {
                            $pagamentos_fatura[] = $row_pagamento;
                        }
                    }

                    $response['success'] = true;
                    $response['data'] = [
                        'fatura' => $fatura_detalhes,
                        'itens' => $itens_fatura,
                        'pagamentos' => $pagamentos_fatura
                    ];
                } else {
                    $response['message'] = "Fatura não encontrada: " . mysqli_error($link);
                }
            }
            break;


        case 'validar_cpf_cnpj_DELETED':
            $cpf_cnpj = $_POST['cpf_cnpj'] ?? '';

            if (empty($cpf_cnpj)) {
                $response['message'] = "CPF/CNPJ é obrigatório.";
            } else {
                $cpf_cnpj = mysqli_real_escape_string($link, $cpf_cnpj);
                $query = "SELECT id_cliente, nome FROM Clientes WHERE cpf_cnpj = '$cpf_cnpj'";
                $result = DBExecute($link, $query);

                if ($result && mysqli_num_rows($result) > 0) {
                    $cliente_info = mysqli_fetch_assoc($result);
                    $response['success'] = true;
                    $response['message'] = "Login bem-sucedido!";
                    $response['data'] = [
                        'id_cliente' => $cliente_info['id_cliente'],
                        'nome_cliente' => $cliente_info['nome']
                    ];
                } else {
                    $response['message'] = "CPF/CNPJ não encontrado ou inválido.";
                }
            }
            break;

        case 'vincular_recorrencia': // Adicionar uma nova recorrência
            $id_cliente = $_POST['id_cliente'] ?? '';
            $id_servico = $_POST['id_servico'] ?? '';
            $quantidade = $_POST['quantidade'] ?? '';
            $valor_sugerido_recorrencia = $_POST['valor_sugerido_recorrencia'] ?? '';
            $tipo_periodo = $_POST['tipo_periodo'] ?? '';
            $intervalo = $_POST['intervalo'] ?? '';
            $data_inicio_cobranca = $_POST['data_inicio_cobranca'] ?? '';
            $data_fim_cobranca = $_POST['data_fim_cobranca'] ?? NULL;
            $tipo_cobranca = in_array($_POST['tipo_cobranca'] ?? '', ['COMERCIAL', 'CORTESIA', 'TESTE']) ? $_POST['tipo_cobranca'] : 'COMERCIAL';
            $motivo_cortesia = mysqli_real_escape_string($link, trim($_POST['motivo_cortesia'] ?? ''));

            // Validação de valor: se for CORTESIA ou TESTE, o valor pode ser 0 ou referencial. Se for COMERCIAL, deve ser > 0.
            $valorValido = is_numeric($valor_sugerido_recorrencia) && ($tipo_cobranca !== 'COMERCIAL' ? $valor_sugerido_recorrencia >= 0 : $valor_sugerido_recorrencia > 0);

            if (empty($id_cliente) || empty($id_servico) || !is_numeric($quantidade) || $quantidade <= 0 || !$valorValido || empty($tipo_periodo) || !is_numeric($intervalo) || $intervalo <= 0 || empty($data_inicio_cobranca)) {
                $response['message'] = "Preencha todos os campos obrigatórios da recorrência corretamente.";
            } else {
                $id_cliente = mysqli_real_escape_string($link, $id_cliente);
                $id_servico = mysqli_real_escape_string($link, $id_servico);
                $quantidade = mysqli_real_escape_string($link, $quantidade);
                $valor_sugerido_recorrencia = mysqli_real_escape_string($link, $valor_sugerido_recorrencia);
                $tipo_periodo = mysqli_real_escape_string($link, $tipo_periodo);
                $intervalo = mysqli_real_escape_string($link, $intervalo);
                $data_inicio_cobranca = mysqli_real_escape_string($link, $data_inicio_cobranca);
                $data_fim_cobranca = $data_fim_cobranca ? "'" . mysqli_real_escape_string($link, $data_fim_cobranca) . "'" : "NULL";

                // Novos Campos Fiscais (Overrides)
                $item_lista_servico = mysqli_real_escape_string($link, $_POST['item_lista_servico'] ?? '');
                $aliquota_iss = !empty($_POST['aliquota_iss']) ? "'" . mysqli_real_escape_string($link, $_POST['aliquota_iss']) . "'" : "NULL";

                // ISS Retido: Checkbox/Select logic. Se vazio (NULL/Default), envia NULL. Se 0 ou 1, envia valor.
                $iss_retido_input = $_POST['iss_retido'] ?? '';
                $iss_retido = ($iss_retido_input === '1' || $iss_retido_input === '0') ? "'$iss_retido_input'" : "NULL";

                $descricao_personalizada = mysqli_real_escape_string($link, $_POST['descricao_personalizada'] ?? '');
                $descricao_fiscal = mysqli_real_escape_string($link, $_POST['descricao_fiscal'] ?? '');

                $dia_vencimento_input = $_POST['dia_vencimento'] ?? '';
                $dia_vencimento = (!empty($dia_vencimento_input) && (int) $dia_vencimento_input >= 1 && (int) $dia_vencimento_input <= 31) ? (int) $dia_vencimento_input : "NULL";

                // V2 Refinements
                $codigo_cnae = mysqli_real_escape_string($link, $_POST['codigo_cnae'] ?? '');
                $codigo_nbs = mysqli_real_escape_string($link, $_POST['codigo_nbs'] ?? '');
                $codigo_tributacao_municipio = mysqli_real_escape_string($link, $_POST['codigo_tributacao_municipio'] ?? '');

                $query = "INSERT INTO Recorrencias (id_cliente, id_servico, quantidade, valor_sugerido_recorrencia, tipo_periodo, tipo_cobranca, motivo_cortesia, intervalo, dia_vencimento, data_inicio_cobranca, data_fim_cobranca, item_lista_servico, aliquota_iss, iss_retido, descricao_personalizada, descricao_fiscal, codigo_cnae, codigo_nbs, codigo_tributacao_municipio)
                          VALUES ('$id_cliente', '$id_servico', '$quantidade', '$valor_sugerido_recorrencia', '$tipo_periodo', '$tipo_cobranca', '$motivo_cortesia', '$intervalo', $dia_vencimento, '$data_inicio_cobranca', $data_fim_cobranca, '$item_lista_servico', $aliquota_iss, $iss_retido, '$descricao_personalizada', '$descricao_fiscal', '$codigo_cnae', '$codigo_nbs', '$codigo_tributacao_municipio')";

                $result = DBExecute($link, $query);

                if ($result) {
                    $new_id_recorrencia = mysqli_insert_id($link);
                    $response['success'] = true;
                    $response['message'] = "Recorrência vinculada com sucesso!";

                    // Salva dados do SaaS se enviados
                    if (!empty($_POST['saas_slug_instancia'])) {
                        require_once __DIR__ . '/helpers/SaasProvisionerHelper.php';
                        SaasProvisionerHelper::saveTenant(
                            (int)$new_id_recorrencia,
                            (int)$id_cliente,
                            [
                                'slug_instancia' => $_POST['saas_slug_instancia'],
                                'subdominio' => $_POST['saas_subdominio'] ?? '',
                                'dominio_customizado' => $_POST['saas_dominio_customizado'] ?? '',
                                'namespace_k8s' => 'tenant-' . trim($_POST['saas_slug_instancia']),
                                'db_name' => $_POST['saas_db_name'] ?? '',
                                'db_user' => $_POST['saas_db_user'] ?? '',
                                'db_password' => $_POST['saas_db_password'] ?? '',
                                'db_host' => $_POST['saas_db_host'] ?? '',
                                'db_port' => !empty($_POST['saas_db_port']) ? (int)$_POST['saas_db_port'] : 3306,
                                'app_mode_vet' => isset($_POST['saas_app_mode_vet']) ? (int)$_POST['saas_app_mode_vet'] : 1,
                                'app_master_key' => $_POST['saas_app_master_key'] ?? '',
                                'custom_envs' => $_POST['saas_custom_envs'] ?? '',
                                'versao_imagem' => $_POST['saas_versao_imagem'] ?? 'dinovatech:latest',
                                'readiness_path' => $_POST['saas_readiness_path'] ?? '/dinovatech/login.php',
                                'volume_mount_path' => $_POST['saas_volume_mount_path'] ?? '',
                                'volume_host_path' => $_POST['saas_volume_host_path'] ?? '',
                                'limite_memoria' => $_POST['saas_limite_memoria'] ?? '128Mi',
                                'limite_cpu' => $_POST['saas_limite_cpu'] ?? '250m'
                            ],
                            $link
                        );
                    }
                } else {
                    $mysql_error_code = mysqli_errno($link);
                    if ($mysql_error_code == 1062) { // Duplicate entry for UNIQUE constraint
                        $response['message'] = "Erro: Esta regra de recorrência já existe para este cliente e serviço.";
                    } else {
                        $response['message'] = "Erro ao vincular recorrência: " . mysqli_error($link);
                    }
                }
            }
            break;

        case 'get_cliente_recorrencias': // Obter recorrências de um cliente
            $id_cliente = $_POST['id_cliente'] ?? '';
            $recorrencias = [];

            if (empty($id_cliente)) {
                $response['message'] = "ID do cliente é obrigatório.";
            } else {
                $id_cliente = mysqli_real_escape_string($link, $id_cliente);
                $query = "SELECT R.*, S.nome_servico FROM Recorrencias R JOIN Servicos S ON R.id_servico = S.id_servico WHERE R.id_cliente = '$id_cliente' ORDER BY R.data_inicio_cobranca DESC";
                $result = DBExecute($link, $query);

                if ($result) {
                    while ($row = mysqli_fetch_assoc($result)) {
                        $recorrencias[] = $row;
                    }
                    $response['success'] = true;
                    $response['data'] = $recorrencias;
                } else {
                    $response['message'] = "Erro ao buscar recorrências: " . mysqli_error($link);
                }
            }
            break;

        case 'remover_recorrencia': // Remover uma recorrência
            $id_recorrencia = $_POST['id_recorrencia'] ?? '';

            if (empty($id_recorrencia)) {
                $response['message'] = "ID da recorrência é obrigatório para remoção.";
            } else {
                $id_recorrencia = mysqli_real_escape_string($link, $id_recorrencia);
                $query = "DELETE FROM Recorrencias WHERE id_recorrencia = '$id_recorrencia'";
                $result = DBExecute($link, $query);

                if ($result) {
                    $response['success'] = true;
                    $response['message'] = "Recorrência removida com sucesso!";
                } else {
                    $response['message'] = "Erro ao remover recorrência: " . mysqli_error($link);
                }
            }
            break;

        case 'editar_recorrencia':
            $id_recorrencia = $_POST['id_recorrencia'] ?? '';
            $id_cliente = $_POST['id_cliente'] ?? '';
            $id_servico = $_POST['id_servico'] ?? '';
            $quantidade = $_POST['quantidade'] ?? '';
            $valor_sugerido_recorrencia = $_POST['valor_sugerido_recorrencia'] ?? '';
            $tipo_periodo = $_POST['tipo_periodo'] ?? '';
            $intervalo = $_POST['intervalo'] ?? '';
            $data_inicio_cobranca = $_POST['data_inicio_cobranca'] ?? '';
            $data_fim_cobranca = $_POST['data_fim_cobranca'] ?? NULL;
            $tipo_cobranca = in_array($_POST['tipo_cobranca'] ?? '', ['COMERCIAL', 'CORTESIA', 'TESTE']) ? $_POST['tipo_cobranca'] : 'COMERCIAL';
            $motivo_cortesia = mysqli_real_escape_string($link, trim($_POST['motivo_cortesia'] ?? ''));

            // Validação de valor: se for CORTESIA ou TESTE, o valor pode ser 0 ou referencial. Se for COMERCIAL, deve ser > 0.
            $valorValido = is_numeric($valor_sugerido_recorrencia) && ($tipo_cobranca !== 'COMERCIAL' ? $valor_sugerido_recorrencia >= 0 : $valor_sugerido_recorrencia > 0);

            if (empty($id_recorrencia) || empty($id_cliente) || empty($id_servico) || !is_numeric($quantidade) || $quantidade <= 0 || !$valorValido || empty($tipo_periodo) || !is_numeric($intervalo) || $intervalo <= 0 || empty($data_inicio_cobranca)) {
                $response['message'] = "Preencha todos os campos obrigatórios da recorrência corretamente para edição.";
            } else {
                $id_recorrencia = mysqli_real_escape_string($link, $id_recorrencia);
                $id_cliente = mysqli_real_escape_string($link, $id_cliente);
                $id_servico = mysqli_real_escape_string($link, $id_servico);
                $quantidade = mysqli_real_escape_string($link, $quantidade);
                $valor_sugerido_recorrencia = mysqli_real_escape_string($link, $valor_sugerido_recorrencia);
                $tipo_periodo = mysqli_real_escape_string($link, $tipo_periodo);
                $intervalo = mysqli_real_escape_string($link, $intervalo);
                $data_inicio_cobranca = mysqli_real_escape_string($link, $data_inicio_cobranca);
                $data_fim_cobranca = $data_fim_cobranca ? "'" . mysqli_real_escape_string($link, $data_fim_cobranca) . "'" : "NULL";

                $dia_vencimento_input = $_POST['dia_vencimento'] ?? '';
                $dia_vencimento = (!empty($dia_vencimento_input) && (int) $dia_vencimento_input >= 1 && (int) $dia_vencimento_input <= 31) ? (int) $dia_vencimento_input : "NULL";

                // Novos Campos Fiscais (Overrides) - Edição
                $item_lista_servico = mysqli_real_escape_string($link, $_POST['item_lista_servico'] ?? '');
                $aliquota_iss = !empty($_POST['aliquota_iss']) ? "'" . mysqli_real_escape_string($link, $_POST['aliquota_iss']) . "'" : "NULL";
                $iss_retido_input = $_POST['iss_retido'] ?? '';
                $iss_retido = ($iss_retido_input === '1' || $iss_retido_input === '0') ? "'$iss_retido_input'" : "NULL";
                $descricao_personalizada = mysqli_real_escape_string($link, $_POST['descricao_personalizada'] ?? '');
                $descricao_fiscal = mysqli_real_escape_string($link, $_POST['descricao_fiscal'] ?? '');

                // V2 Refinements - Edição
                $codigo_cnae = mysqli_real_escape_string($link, $_POST['codigo_cnae'] ?? '');
                $codigo_nbs = mysqli_real_escape_string($link, $_POST['codigo_nbs'] ?? '');
                $codigo_tributacao_municipio = mysqli_real_escape_string($link, $_POST['codigo_tributacao_municipio'] ?? '');

                $query = "UPDATE Recorrencias 
                          SET id_cliente='$id_cliente', id_servico='$id_servico', quantidade='$quantidade', valor_sugerido_recorrencia='$valor_sugerido_recorrencia', 
                              tipo_periodo='$tipo_periodo', tipo_cobranca='$tipo_cobranca', motivo_cortesia='$motivo_cortesia', intervalo='$intervalo', dia_vencimento=$dia_vencimento, data_inicio_cobranca='$data_inicio_cobranca', data_fim_cobranca=$data_fim_cobranca,
                              item_lista_servico='$item_lista_servico', aliquota_iss=$aliquota_iss, iss_retido=$iss_retido, descricao_personalizada='$descricao_personalizada', descricao_fiscal='$descricao_fiscal',
                              codigo_cnae='$codigo_cnae', codigo_nbs='$codigo_nbs', codigo_tributacao_municipio='$codigo_tributacao_municipio'
                          WHERE id_recorrencia='$id_recorrencia'";

                $result = DBExecute($link, $query);

                if ($result) {
                    $response['success'] = true;
                    $response['message'] = "Recorrência atualizada com sucesso!";

                    // Salva/atualiza dados do SaaS se enviados
                    if (!empty($_POST['saas_slug_instancia'])) {
                        require_once __DIR__ . '/helpers/SaasProvisionerHelper.php';
                        SaasProvisionerHelper::saveTenant(
                            (int)$id_recorrencia,
                            (int)$id_cliente,
                            [
                                'slug_instancia' => $_POST['saas_slug_instancia'],
                                'subdominio' => $_POST['saas_subdominio'] ?? '',
                                'dominio_customizado' => $_POST['saas_dominio_customizado'] ?? '',
                                'namespace_k8s' => 'tenant-' . trim($_POST['saas_slug_instancia']),
                                'db_name' => $_POST['saas_db_name'] ?? '',
                                'db_user' => $_POST['saas_db_user'] ?? '',
                                'db_password' => $_POST['saas_db_password'] ?? '',
                                'db_host' => $_POST['saas_db_host'] ?? '',
                                'db_port' => !empty($_POST['saas_db_port']) ? (int)$_POST['saas_db_port'] : 3306,
                                'app_mode_vet' => isset($_POST['saas_app_mode_vet']) ? (int)$_POST['saas_app_mode_vet'] : 1,
                                'app_master_key' => $_POST['saas_app_master_key'] ?? '',
                                'custom_envs' => $_POST['saas_custom_envs'] ?? '',
                                'versao_imagem' => $_POST['saas_versao_imagem'] ?? 'dinovatech:latest',
                                'readiness_path' => $_POST['saas_readiness_path'] ?? '/dinovatech/login.php',
                                'volume_mount_path' => $_POST['saas_volume_mount_path'] ?? '',
                                'volume_host_path' => $_POST['saas_volume_host_path'] ?? '',
                                'limite_memoria' => $_POST['saas_limite_memoria'] ?? '128Mi',
                                'limite_cpu' => $_POST['saas_limite_cpu'] ?? '250m'
                            ],
                            $link
                        );
                    }
                } else {
                    $response['message'] = "Erro ao atualizar recorrência: " . mysqli_error($link);
                }
            }
            break;

        case 'saas_provision_pod':
            $id_tenant = (int)($_POST['id_tenant'] ?? 0);
            if ($id_tenant <= 0) {
                $response['message'] = "ID do tenant inválido.";
            } else {
                require_once __DIR__ . '/helpers/SaasProvisionerHelper.php';
                $provRes = SaasProvisionerHelper::provisionTenant($id_tenant, $link);
                $response['success'] = $provRes['success'];
                $response['message'] = $provRes['message'];
                $response['data'] = $provRes['data'] ?? null;
            }
            break;

        case 'saas_scale_pod':
            $id_tenant = (int)($_POST['id_tenant'] ?? 0);
            $replicas = isset($_POST['replicas']) ? (int)$_POST['replicas'] : 1;
            if ($id_tenant <= 0) {
                $response['message'] = "ID do tenant inválido.";
            } else {
                require_once __DIR__ . '/helpers/SaasProvisionerHelper.php';
                $scaleRes = SaasProvisionerHelper::scaleTenant($id_tenant, $replicas, $link);
                $response['success'] = $scaleRes['success'];
                $response['message'] = $scaleRes['message'];
            }
            break;

        case 'saas_update_image':
            $id_tenant = (int)($_POST['id_tenant'] ?? 0);
            $new_image = trim($_POST['new_image'] ?? '');
            $readiness_path = isset($_POST['readiness_path']) ? trim($_POST['readiness_path']) : null;
            if ($id_tenant <= 0 || empty($new_image)) {
                $response['message'] = "ID do tenant e nova imagem são obrigatórios.";
            } else {
                require_once __DIR__ . '/helpers/SaasProvisionerHelper.php';
                $upRes = SaasProvisionerHelper::updateTenantImage($id_tenant, $new_image, $link, $readiness_path);
                $response['success'] = $upRes['success'];
                $response['message'] = $upRes['message'];
            }
            break;

        case 'saas_force_pull_restart':
            $id_tenant = (int)($_POST['id_tenant'] ?? 0);
            if ($id_tenant <= 0) {
                $response['message'] = "ID do tenant inválido.";
            } else {
                require_once __DIR__ . '/helpers/SaasProvisionerHelper.php';
                $rstRes = SaasProvisionerHelper::forcePullRestartTenant($id_tenant, $link);
                $response['success'] = $rstRes['success'];
                $response['message'] = $rstRes['message'];
            }
            break;

        case 'saas_get_pod_logs':
            $id_tenant = (int)($_POST['id_tenant'] ?? 0);
            $lines = isset($_POST['lines']) ? (int)$_POST['lines'] : 80;
            if ($id_tenant <= 0) {
                $response['message'] = "ID do tenant inválido.";
            } else {
                require_once __DIR__ . '/helpers/SaasProvisionerHelper.php';
                $logsRes = SaasProvisionerHelper::getTenantLogs($id_tenant, $lines, $link);
                $response['success'] = $logsRes['success'];
                $response['message'] = $logsRes['message'] ?? '';
                $response['data'] = $logsRes;
            }
            break;

        case 'saas_get_live_details':
            $id_tenant = (int)($_POST['id_tenant'] ?? 0);
            if ($id_tenant <= 0) {
                $response['message'] = "ID do tenant inválido.";
            } else {
                require_once __DIR__ . '/helpers/SaasProvisionerHelper.php';
                $details = SaasProvisionerHelper::getTenantLiveDetails($id_tenant, $link);
                $response['success'] = $details['success'];
                $response['message'] = $details['message'] ?? '';
                $response['data'] = $details;
            }
            break;

        case 'saas_sync_all_tenants':
            require_once __DIR__ . '/helpers/SaasProvisionerHelper.php';
            $syncRes = SaasProvisionerHelper::syncAllTenants($link);
            $response['success'] = $syncRes['success'];
            $response['message'] = "Sincronização concluída para {$syncRes['count']} instâncias.";
            $response['data'] = $syncRes;
            break;

        case 'saas_get_tenant_crons':
            $id_tenant = (int)($_POST['id_tenant'] ?? 0);
            if ($id_tenant <= 0) {
                $response['message'] = "ID do tenant inválido.";
            } else {
                require_once __DIR__ . '/helpers/SaasProvisionerHelper.php';
                $response = SaasProvisionerHelper::getTenantCrons($id_tenant, $link);
            }
            break;

        case 'saas_save_tenant_cron':
            $id_tenant = (int)($_POST['id_tenant'] ?? 0);
            if ($id_tenant <= 0) {
                $response['message'] = "ID do tenant inválido.";
            } else {
                require_once __DIR__ . '/helpers/SaasProvisionerHelper.php';
                $cronData = [
                    'id_cron' => (int)($_POST['id_cron'] ?? 0),
                    'nome_job' => $_POST['nome_job'] ?? '',
                    'descricao' => $_POST['descricao'] ?? '',
                    'script_path' => $_POST['script_path'] ?? '',
                    'argumentos' => $_POST['argumentos'] ?? '',
                    'cron_expression' => $_POST['cron_expression'] ?? '0 6 1 * *',
                    'ativo' => isset($_POST['ativo']) ? (int)$_POST['ativo'] : 1
                ];
                $response = SaasProvisionerHelper::saveTenantCron($id_tenant, $cronData, $link);
            }
            break;

        case 'saas_delete_tenant_cron':
            $id_cron = (int)($_POST['id_cron'] ?? 0);
            if ($id_cron <= 0) {
                $response['message'] = "ID da rotina inválido.";
            } else {
                require_once __DIR__ . '/helpers/SaasProvisionerHelper.php';
                $response = SaasProvisionerHelper::deleteTenantCron($id_cron, $link);
            }
            break;

        case 'saas_toggle_tenant_cron':
            $id_cron = (int)($_POST['id_cron'] ?? 0);
            $ativo = (int)($_POST['ativo'] ?? 0);
            if ($id_cron <= 0) {
                $response['message'] = "ID da rotina inválido.";
            } else {
                require_once __DIR__ . '/helpers/SaasProvisionerHelper.php';
                $response = SaasProvisionerHelper::toggleTenantCron($id_cron, $ativo, $link);
            }
            break;

        case 'saas_sync_tenant_crons':
            $id_tenant = (int)($_POST['id_tenant'] ?? 0);
            if ($id_tenant <= 0) {
                $response['message'] = "ID do tenant inválido.";
            } else {
                require_once __DIR__ . '/helpers/SaasProvisionerHelper.php';
                $response = SaasProvisionerHelper::syncTenantCronJobs($id_tenant, $link);
            }
            break;

        case 'incorporar_recorrencias_na_fatura': // Incorporar recorrências em uma fatura
            $id_fatura = $_POST['id_fatura'] ?? '';
            $id_cliente = $_POST['id_cliente'] ?? '';
            $mes_ano_fatura = $_POST['mes_ano_fatura'] ?? ''; // Formato YYYY-MM

            if (empty($id_fatura) || empty($id_cliente) || empty($mes_ano_fatura)) {
                $response['message'] = "Dados insuficientes para incorporar recorrências.";
                break;
            }

            // Validação do formato do mês/ano
            if (!preg_match('/^\d{4}-\d{2}$/', $mes_ano_fatura)) {
                $response['message'] = "Formato de mês/ano inválido. Use YYYY-MM.";
                break;
            }

            // Função para obter o último dia válido do mês
            function getLastValidDayOfMonth($yearMonth)
            {
                $date = new DateTime($yearMonth . '-01');
                return $date->format('t'); // 't' retorna o número de dias no mês
            }

            // Obtém o último dia válido do mês
            $lastValidDay = getLastValidDayOfMonth($mes_ano_fatura);
            $dataInicioMes = $mes_ano_fatura . '-01';
            $dataFimMes = $mes_ano_fatura . '-' . $lastValidDay;

            $id_fatura = mysqli_real_escape_string($link, $id_fatura);
            $id_cliente = mysqli_real_escape_string($link, $id_cliente);
            $dataInicioMes = mysqli_real_escape_string($link, $dataInicioMes);
            $dataFimMes = mysqli_real_escape_string($link, $dataFimMes);

            // 1. Buscar recorrências ativas para o cliente e para o mês/ano da fatura (apenas contratos COMERCIAIS)
            $query_recorrencias = "SELECT R.id_recorrencia, R.id_servico, R.quantidade, R.valor_sugerido_recorrencia, S.nome_servico
									   FROM Recorrencias R
									   JOIN Servicos S ON R.id_servico = S.id_servico
									   WHERE R.id_cliente = '$id_cliente'
										 AND R.data_inicio_cobranca <= '$dataFimMes' 
										 AND (R.data_fim_cobranca IS NULL OR R.data_fim_cobranca >= '$dataInicioMes')
                                         AND (R.tipo_cobranca = 'COMERCIAL' OR R.tipo_cobranca IS NULL)
										 AND NOT EXISTS (SELECT 1 FROM ItensFatura WHERE id_fatura = '$id_fatura' AND id_recorrencia = R.id_recorrencia)";

            $result_recorrencias = DBExecute($link, $query_recorrencias);
            $itens_incorporados = 0;

            if ($result_recorrencias) {
                while ($rec = mysqli_fetch_assoc($result_recorrencias)) {
                    $servico_id = mysqli_real_escape_string($link, $rec['id_servico']);
                    $quantidade = mysqli_real_escape_string($link, $rec['quantidade']);
                    $valor_unitario = mysqli_real_escape_string($link, $rec['valor_sugerido_recorrencia']);
                    $tag = mysqli_real_escape_string($link, "Mensalidade - " . $rec['nome_servico'] . " (" . $mes_ano_fatura . ")");
                    $id_recorrencia_original = mysqli_real_escape_string($link, $rec['id_recorrencia']);

                    // 2. Inserir o item na fatura
                    $query_insert_item = "INSERT INTO ItensFatura (id_fatura, id_servico, quantidade, valor_unitario, tag, id_recorrencia)
											  VALUES ('$id_fatura', '$servico_id', '$quantidade', '$valor_unitario', '$tag', '$id_recorrencia_original')";

                    $item_inserted = DBExecute($link, $query_insert_item);

                    if ($item_inserted) {
                        $itens_incorporados++;
                        // 3. Atualizar a recorrência com a última fatura gerada
                        $query_update_recorrencia = "UPDATE Recorrencias SET ultima_fatura_gerada_mes_ano = '$mes_ano_fatura' WHERE id_recorrencia = '$id_recorrencia_original'";
                        DBExecute($link, $query_update_recorrencia);
                    } else {
                        error_log("Erro ao incorporar item recorrente (Fatura ID: $id_fatura, Recorrência ID: $id_recorrencia_original): " . mysqli_error($link));
                    }
                }

                // 4. Recalcular o total da fatura após todas as inserções
                if ($itens_incorporados > 0) {
                    $query_update_total = "UPDATE Faturas
											   SET valor_total_fatura = (SELECT COALESCE(SUM(quantidade * valor_unitario), 0) FROM ItensFatura WHERE id_fatura = '$id_fatura')
											   WHERE id_fatura = '$id_fatura'";
                    DBExecute($link, $query_update_total);
                }

                $response['success'] = true;
                $response['message'] = "Incorporados $itens_incorporados serviços recorrentes na fatura!";
            } else {
                $response['message'] = "Erro ao buscar recorrências para incorporação: " . mysqli_error($link);
            }
            break;

        case 'executar_cron_recorrencias_manual':
            require_once __DIR__ . '/helpers/CronRecorrenciasHelper.php';
            $competencia = $_POST['competencia'] ?? date('m/Y');
            $resCron = CronRecorrenciasHelper::processarRecorrencias($competencia, 'manual');
            $response = $resCron;
            break;

        case 'registrar_pagamento':
            $id_fatura = $_POST['id_fatura'] ?? '';
            $valor_pago = $_POST['valor_pago'] ?? '';
            $data_pagamento = $_POST['data_pagamento'] ?? '';
            $observacao = $_POST['observacao'] ?? ''; // Pode ser vazio
            $itens_pagos_json = $_POST['itens_pagos_json'] ?? '[]';

            if (empty($id_fatura) || empty($valor_pago) || empty($data_pagamento)) {
                $response['message'] = "ID da Fatura, Valor e Data são obrigatórios.";
            } else {
                // ** CORREÇÃO: Garante que todos os valores de texto sejam escapados e colocados entre aspas **
                // Isso evita erros de sintaxe SQL se um campo como 'observacao' estiver vazio.
                $id_fatura_safe = mysqli_real_escape_string($link, $id_fatura);
                $valor_pago_safe = mysqli_real_escape_string($link, $valor_pago);
                $data_pagamento_safe = mysqli_real_escape_string($link, $data_pagamento);
                $observacao_safe = mysqli_real_escape_string($link, $observacao);
                $itens_pagos_json_safe = mysqli_real_escape_string($link, $itens_pagos_json);

                $query = "INSERT INTO Pagamentos (id_fatura, valor_pago, data_pagamento, status_pagamento, observacao, itens_pagos_json) 
						  VALUES ('{$id_fatura_safe}', '{$valor_pago_safe}', '{$data_pagamento_safe}', 'Confirmado', '{$observacao_safe}', '{$itens_pagos_json_safe}')";

                if (DBExecute($link, $query)) {
                    // Após registrar o pagamento, verifica se a fatura deve ser liquidada
                    $query_total_pago = "SELECT SUM(valor_pago) as total_pago FROM Pagamentos WHERE id_fatura = '{$id_fatura_safe}' AND status_pagamento = 'Confirmado'";
                    $result_total_pago = DBExecute($link, $query_total_pago);
                    $total_pago_data = mysqli_fetch_assoc($result_total_pago);
                    $total_pago = (float) $total_pago_data['total_pago'];

                    // Use Helper to get Net Total (Less Retentions/Discounts)
                    $totals = AppHelper::calculateFaturaTotals($link, $id_fatura_safe);
                    $valor_para_liquidar = (float) $totals['valor_liquido'];

                    if ($total_pago >= $valor_para_liquidar - 0.01) { // 1 cent tolerance
                        $query_update_fatura = "UPDATE Faturas SET status = 'Liquidada' WHERE id_fatura = '{$id_fatura_safe}'";
                        DBExecute($link, $query_update_fatura);
                    }

                    $response['success'] = true;
                    $response['message'] = "Pagamento registrado com sucesso!";
                } else {
                    $response['message'] = "Erro ao registrar pagamento: " . mysqli_error($link);
                }
            }
            break;


        case 'estornar_pagamento': // Estornar um pagamento
            $id_pagamento = $_POST['id_pagamento'] ?? '';
            $id_fatura = $_POST['id_fatura'] ?? ''; // Necessário para recalcular status da fatura

            if (empty($id_pagamento) || empty($id_fatura)) {
                $response['message'] = "ID do pagamento ou ID da fatura é obrigatório para estorno.";
            } else {
                $id_pagamento = mysqli_real_escape_string($link, $id_pagamento);
                $id_fatura = mysqli_real_escape_string($link, $id_fatura);

                // 1. Mudar o status do pagamento para 'Cancelado'
                $query_estornar_pagamento = "UPDATE Pagamentos SET status_pagamento = 'Cancelado' WHERE id_pagamento = '$id_pagamento'";
                $result_estornar = DBExecute($link, $query_estornar_pagamento);

                if ($result_estornar) {
                    // 2. Recalcular o total pago da fatura e atualizar o status
                    $query_total_pago = "SELECT COALESCE(SUM(valor_pago), 0) as total_pago FROM Pagamentos WHERE id_fatura = '$id_fatura' AND status_pagamento = 'Confirmado'";
                    $res_total = DBExecute($link, $query_total_pago);
                    $total_pago = (float) mysqli_fetch_assoc($res_total)['total_pago'];

                    $totals = AppHelper::calculateFaturaTotals($link, $id_fatura);
                    $valor_liquido = (float) $totals['valor_liquido'];

                    $novo_status = ($total_pago >= $valor_liquido - 0.01) ? 'Liquidada' : 'Em Aberto';

                    $query_update_fatura_status = "UPDATE Faturas SET status = '$novo_status' WHERE id_fatura = '$id_fatura'";
                    DBExecute($link, $query_update_fatura_status);

                    $response['success'] = true;
                    $response['message'] = "Pagamento estornado com sucesso!";
                } else {
                    $response['message'] = "Erro ao estornar pagamento: " . mysqli_error($link);
                }
            }
            break;

        case 'editar_fatura_dados':
            $id_fatura = $_POST['id_fatura'] ?? '';
            $data_vencimento = $_POST['data_vencimento'] ?? '';
            $desconto_valor = $_POST['desconto_valor'] ?? '0.00';
            $desconto_tipo = $_POST['desconto_tipo'] ?? 'percentual';
            $permitir_pagamento_parcial = isset($_POST['permitir_pagamento_parcial']) ? '1' : '0';

            if (empty($id_fatura)) {
                $response['message'] = "ID da fatura obrigatório.";
            } else {
                $id_fatura = mysqli_real_escape_string($link, $id_fatura);
                $desconto_valor = mysqli_real_escape_string($link, $desconto_valor);
                $desconto_tipo = mysqli_real_escape_string($link, $desconto_tipo);

                $set_clause = "desconto_valor = '$desconto_valor',
                               desconto_tipo = '$desconto_tipo',
                               permitir_pagamento_parcial = '$permitir_pagamento_parcial'";

                if (!empty($data_vencimento)) {
                    $data_vencimento = mysqli_real_escape_string($link, $data_vencimento);
                    $set_clause .= ", data_vencimento = '$data_vencimento'";
                }

                $query = "UPDATE Faturas SET $set_clause WHERE id_fatura = '$id_fatura'";

                if (DBExecute($link, $query)) {
                    $response['success'] = true;
                    $response['message'] = "Dados da fatura atualizados!";
                } else {
                    $response['message'] = "Erro ao atualizar fatura: " . mysqli_error($link);
                }
            }
            break;

        case 'validar_cpf_cnpj':
            $cpf_cnpj = $_POST['cpf_cnpj'] ?? '';

            if (empty($cpf_cnpj)) {
                $response['message'] = "CPF/CNPJ é obrigatório.";
            } else {
                $cpf_cnpj = mysqli_real_escape_string($link, $cpf_cnpj);
                $query = "SELECT id_cliente, nome FROM Clientes WHERE cpf_cnpj = '$cpf_cnpj'";
                $result = DBExecute($link, $query);

                if ($result && mysqli_num_rows($result) > 0) {
                    $cliente_info = mysqli_fetch_assoc($result);

                    // Set Session for Client
                    $_SESSION['cliente_id'] = $cliente_info['id_cliente'];
                    $_SESSION['cliente_nome'] = $cliente_info['nome'];

                    $response['success'] = true;
                    $response['message'] = "Login bem-sucedido!";
                    $response['data'] = [
                        'id_cliente' => $cliente_info['id_cliente'],
                        'nome_cliente' => $cliente_info['nome']
                    ];
                } else {
                    $response['message'] = "CPF/CNPJ não encontrado ou inválido.";
                }
            }
            break;

        case 'get_dashboard_stats':
            // Filtros Dashboard
            $mes = $_POST['mes'] ?? '';
            $id_cliente = $_POST['id_cliente'] ?? '';
            $id_servico = $_POST['id_servico'] ?? '';

            // Cláusulas WHERE comuns
            $where_fatura_base = "1=1";
            if (!empty($id_cliente)) {
                $id_cliente_safe = mysqli_real_escape_string($link, $id_cliente);
                $where_fatura_base .= " AND f.id_cliente = '$id_cliente_safe'";
            }

            // Se filtra serviço, precisamos garantir que as faturas contenham o serviço
            // (Isso já filtra a lista de faturas relevantes)
            if (!empty($id_servico)) {
                $id_servico_safe = mysqli_real_escape_string($link, $id_servico);
                $where_fatura_base .= " AND f.id_fatura IN (SELECT id_fatura FROM ItensFatura WHERE id_servico = '$id_servico_safe')";
            }

            // Cláusula de Mês (Opcional)
            $where_mes_pagamento = "1=1";
            $where_mes_vencimento = "1=1";
            $titulo_faturado = "Total Recebido (Geral)";
            $titulo_aberto = "A Receber (Geral)";

            if (!empty($mes)) {
                $mes_safe = mysqli_real_escape_string($link, $mes);
                $where_mes_pagamento = "DATE_FORMAT(p.data_pagamento, '%Y-%m') = '$mes_safe'";
                $where_mes_vencimento = "DATE_FORMAT(f.data_vencimento, '%Y-%m') = '$mes_safe'";
                $titulo_faturado = "Total Recebido (Mês)";
                $titulo_aberto = "A Receber (Mês)";
            }

            // --- LÓGICA DE CÁLCULO ---
            // Se tiver filtro de serviço, fazemos cálculo proporcional.
            // Se NÃO tiver, usamos o valor total da fatura/pagamento.

            if (!empty($id_servico)) {
                $id_servico_safe = mysqli_real_escape_string($link, $id_servico);

                // Subquery para obter o valor total deste serviço específico dentro de uma fatura
                $sql_servico_valor = "(SELECT COALESCE(SUM(it.quantidade * it.valor_unitario), 0) 
                                       FROM ItensFatura it 
                                       WHERE it.id_fatura = f.id_fatura AND it.id_servico = '$id_servico_safe')";

                // Fórmula da Proporção: (ValorServico / ValorTotalFatura)
                // Usamos GREATEST(..., 1) para evitar divisão por zero se fatura estiver zerada (improvável, mas seguro)
                $sql_proporcao = "($sql_servico_valor / GREATEST(f.valor_total_fatura, 1))";


                // 1. Total Faturado (Proporcional ao serviço)
                $query_faturado = "SELECT SUM(p.valor_pago * $sql_proporcao) as total 
                                   FROM Pagamentos p 
                                   JOIN Faturas f ON p.id_fatura = f.id_fatura 
                                   WHERE p.status_pagamento = 'Confirmado' 
                                   AND $where_mes_pagamento
                                   AND $where_fatura_base";

                // 2. Total a Receber (Em Aberto - Proporcional ao saldo devedor)
                // SaldoDevedor = (FaturaTotal - TotalPago)
                // ValorServicoReceber = SaldoDevedor * Proporcao
                $query_aberto = "SELECT SUM(
                                    (f.valor_total_fatura - (SELECT COALESCE(SUM(p2.valor_pago),0) FROM Pagamentos p2 WHERE p2.id_fatura = f.id_fatura AND p2.status_pagamento = 'Confirmado')) 
                                    * $sql_proporcao
                                 ) as total 
                                 FROM Faturas f 
                                 WHERE f.status = 'Em Aberto' 
                                 AND $where_mes_vencimento
                                 AND $where_fatura_base";

                // 3. Total Atrasado (Proporcional)
                $hoje = date('Y-m-d');
                $query_atrasado = "SELECT SUM(
                                    (f.valor_total_fatura - (SELECT COALESCE(SUM(p2.valor_pago),0) FROM Pagamentos p2 WHERE p2.id_fatura = f.id_fatura AND p2.status_pagamento = 'Confirmado')) 
                                    * $sql_proporcao
                                   ) as total 
                                   FROM Faturas f 
                                   WHERE f.status = 'Em Aberto' 
                                   AND f.data_vencimento < '$hoje'
                                   AND $where_fatura_base";

                // 5. Gráfico (Proporcional)
                $query_grafico = "SELECT DATE_FORMAT(p.data_pagamento, '%Y-%m') as mes, 
                                         SUM(p.valor_pago * $sql_proporcao) as total
                                  FROM Pagamentos p 
                                  JOIN Faturas f ON p.id_fatura = f.id_fatura
                                  WHERE p.status_pagamento = 'Confirmado' 
                                  AND p.data_pagamento >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
                                  AND $where_fatura_base
                                  GROUP BY mes 
                                  ORDER BY mes ASC";

            } else {
                // --- LÓGICA PADRÃO (SEM FILTRO DE SERVIÇO) ---

                // 1. Total Faturado
                $query_faturado = "SELECT SUM(p.valor_pago) as total 
                                   FROM Pagamentos p 
                                   JOIN Faturas f ON p.id_fatura = f.id_fatura 
                                   WHERE p.status_pagamento = 'Confirmado' 
                                   AND $where_mes_pagamento
                                   AND $where_fatura_base";

                // 2. Total a Receber (Em Aberto)
                $query_aberto = "SELECT SUM(f.valor_total_fatura - (SELECT COALESCE(SUM(p2.valor_pago),0) FROM Pagamentos p2 WHERE p2.id_fatura = f.id_fatura AND p2.status_pagamento = 'Confirmado')) as total 
                                 FROM Faturas f 
                                 WHERE f.status = 'Em Aberto' 
                                 AND $where_mes_vencimento
                                 AND $where_fatura_base";

                // 3. Total Atrasado
                $hoje = date('Y-m-d');
                $query_atrasado = "SELECT SUM(f.valor_total_fatura - (SELECT COALESCE(SUM(p2.valor_pago),0) FROM Pagamentos p2 WHERE p2.id_fatura = f.id_fatura AND p2.status_pagamento = 'Confirmado')) as total 
                                   FROM Faturas f 
                                   WHERE f.status = 'Em Aberto' 
                                   AND f.data_vencimento < '$hoje'
                                   AND $where_fatura_base";

                // 5. Gráfico
                $query_grafico = "SELECT DATE_FORMAT(p.data_pagamento, '%Y-%m') as mes, SUM(p.valor_pago) as total
                                  FROM Pagamentos p 
                                  JOIN Faturas f ON p.id_fatura = f.id_fatura
                                  WHERE p.status_pagamento = 'Confirmado' 
                                  AND p.data_pagamento >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
                                  AND $where_fatura_base
                                  GROUP BY mes 
                                  ORDER BY mes ASC";
            }

            // Executa as queries calculadas acima
            $result_faturado = DBExecute($link, $query_faturado);
            $total_faturado = mysqli_fetch_assoc($result_faturado)['total'] ?? 0;

            $result_aberto = DBExecute($link, $query_aberto);
            $total_aberto = mysqli_fetch_assoc($result_aberto)['total'] ?? 0;

            $result_atrasado = DBExecute($link, $query_atrasado);
            $total_atrasado = mysqli_fetch_assoc($result_atrasado)['total'] ?? 0;

            // 4. Faturas Recentes (Prioriza faturas Em Aberto e Atrasadas em primeiro lugar)
            $query_recentes = "SELECT f.id_fatura, c.nome, f.valor_total_fatura, f.status, f.data_vencimento 
                               FROM Faturas f 
                               JOIN Clientes c ON f.id_cliente = c.id_cliente 
                               WHERE $where_fatura_base
                               ORDER BY (CASE WHEN f.status = 'Em Aberto' THEN 0 WHEN f.status = 'Atrasada' THEN 1 ELSE 2 END) ASC, f.id_fatura DESC LIMIT 5";
            $result_recentes = DBExecute($link, $query_recentes);
            $recentes = [];
            while ($row = mysqli_fetch_assoc($result_recentes)) {
                $recentes[] = $row;
            }

            // Executa Gráfico
            $result_grafico = DBExecute($link, $query_grafico);
            $grafico_data = [];
            $labels = [];
            $values = [];

            while ($row = mysqli_fetch_assoc($result_grafico)) {
                $labels[] = date('m/Y', strtotime($row['mes'] . '-01'));
                $values[] = (float) $row['total'];
            }

            // Obter totais de despesas do mês para o balanço consolidado
            $mesDesp = !empty($mes) ? mysqli_real_escape_string($link, $mes) : date('Y-m');
            $qDespTot = "
                SELECT 
                    COALESCE(SUM(CASE WHEN status = 'Liquidada' THEN valor_pago ELSE 0 END), 0) as total_pago,
                    COALESCE(SUM(CASE WHEN status = 'Em Aberto' THEN valor ELSE 0 END), 0) as total_a_pagar,
                    COALESCE(SUM(CASE WHEN status != 'Cancelada' THEN valor ELSE 0 END), 0) as total_despesas
                FROM Despesas
                WHERE data_competencia = '$mesDesp' AND (recorrencia_ativa = 0 OR data_competencia = '$mesDesp')
            ";
            $resDespTot = @DBExecute($link, $qDespTot);
            $despesasPagas = 0.00;
            $despesasAPagar = 0.00;
            $despesasTotal = 0.00;
            if ($resDespTot && $rDT = mysqli_fetch_assoc($resDespTot)) {
                $despesasPagas = (float)$rDT['total_pago'];
                $despesasAPagar = (float)$rDT['total_a_pagar'];
                $despesasTotal = (float)$rDT['total_despesas'];
            }

            $saldoRealizado = (float)$total_faturado - $despesasPagas;
            $saldoPrevisto = ((float)$total_faturado + (float)$total_aberto) - $despesasTotal;

            $response['success'] = true;
            $response['data'] = [
                'total_faturado' => $total_faturado,
                'total_aberto' => $total_aberto,
                'total_atrasado' => $total_atrasado,
                'despesas_pagas' => $despesasPagas,
                'despesas_a_pagar' => $despesasAPagar,
                'despesas_total' => $despesasTotal,
                'saldo_realizado' => $saldoRealizado,
                'saldo_previsto' => $saldoPrevisto,
                'faturas_recentes' => $recentes,
                'grafico' => [
                    'labels' => $labels,
                    'values' => $values
                ],
                'titulo_faturado' => $titulo_faturado,
                'titulo_aberto' => $titulo_aberto
            ];
            break;

        case 'get_atendimentos_recentes':
            $page = isset($_POST['page']) ? (int)$_POST['page'] : 1;
            if ($page < 1) $page = 1;
            $limit = isset($_POST['limit']) ? (int)$_POST['limit'] : 10;
            if ($limit < 1) $limit = 10;
            $offset = ($page - 1) * $limit;

            // Total count
            $qCount = "SELECT COUNT(*) as total FROM Atendimentos";
            $rCount = DBExecute($link, $qCount);
            $total = 0;
            if ($rCount && $rowC = mysqli_fetch_assoc($rCount)) {
                $total = (int)$rowC['total'];
            }
            $totalPages = $total > 0 ? (int)ceil($total / $limit) : 1;

            // Fetch items
            $qAtend = "SELECT 
                        a.id_atendimento,
                        a.id_pet,
                        a.data_atendimento,
                        a.queixa_principal,
                        a.diagnostico,
                        p.nome as pet_nome,
                        p.especie as pet_especie,
                        c.nome as tutor_nome,
                        v.nome as vet_nome
                      FROM Atendimentos a
                      LEFT JOIN Pets p ON a.id_pet = p.id_pet
                      LEFT JOIN Clientes c ON p.id_cliente = c.id_cliente
                      LEFT JOIN Veterinarios v ON a.id_vet = v.id_vet
                      ORDER BY a.data_atendimento DESC, a.id_atendimento DESC
                      LIMIT $offset, $limit";
            $rAtend = DBExecute($link, $qAtend);
            $items = [];
            if ($rAtend) {
                while ($row = mysqli_fetch_assoc($rAtend)) {
                    $items[] = $row;
                }
            }

            $response['success'] = true;
            $response['data'] = [
                'items' => $items,
                'page' => $page,
                'per_page' => $limit,
                'total' => $total,
                'total_pages' => $totalPages
            ];
            break;

        case 'get_cliente_dashboard_data':
            $id_cliente = $_SESSION['cliente_id'] ?? ($_POST['id_cliente'] ?? '');
            if (empty($id_cliente)) {
                $response['message'] = "Sessão de cliente expirada ou ID não fornecido.";
                break;
            }

            $id_cliente_safe = mysqli_real_escape_string($link, $id_cliente);

            // 1. Dados Cadastrais do Cliente
            $qCliente = "SELECT id_cliente, nome, cpf_cnpj, email, telefone, endereco, numero, complemento, bairro, cep, uf, codigo_municipio, google_calendar_id FROM Clientes WHERE id_cliente = '$id_cliente_safe'";
            $rCliente = DBExecute($link, $qCliente);
            $clienteData = mysqli_fetch_assoc($rCliente);

            // 2. Faturas (Estatísticas e Próximo Vencimento)
            // 2. Faturas (Estatísticas e Próximo Vencimento)
            // Ordena as faturas das mais recentes para as mais antigas
            $qFaturas = "SELECT F.id_fatura, F.data_emissao, F.data_vencimento, F.valor_total_fatura, F.status,
                                COALESCE(SUM(P.valor_pago), 0) AS total_pago_fatura,
                                MAX(P.data_pagamento) AS data_pagamento
                         FROM Faturas F
                         LEFT JOIN Pagamentos P ON F.id_fatura = P.id_fatura AND P.status_pagamento = 'Confirmado'
                         WHERE F.id_cliente = '$id_cliente_safe'
                         GROUP BY F.id_fatura
                         ORDER BY F.data_vencimento DESC, F.data_emissao DESC, F.id_fatura DESC";
            $rFaturas = DBExecute($link, $qFaturas);
            $faturasList = [];
            $totalAbertoVal = 0.0;
            $countAberto = 0;
            $totalPagoVal = 0.0;
            $countPago = 0;
            $proximaFaturaPendente = null;

            if ($rFaturas) {
                while ($f = mysqli_fetch_assoc($rFaturas)) {
                    $faturasList[] = $f;
                    $isLiq = ($f['status'] === 'Liquidada');
                    if ($isLiq) {
                        $totalPagoVal += (float)$f['valor_total_fatura'];
                        $countPago++;
                    } else {
                        $totalAbertoVal += (float)$f['valor_total_fatura'];
                        $countAberto++;
                        // A próxima fatura pendente é a que possui o vencimento mais urgente/próximo
                        if (!$proximaFaturaPendente || $f['data_vencimento'] < $proximaFaturaPendente['data_vencimento']) {
                            $proximaFaturaPendente = $f;
                        }
                    }
                }
            }

            // 3. Agendamentos do Cliente
            $qAgend = "SELECT a.id_agendamento, a.titulo, a.data_inicio, a.data_fim, a.status,
                              p.nome as pet_nome, v.nome as vet_nome
                       FROM Agendamentos a
                       LEFT JOIN Pets p ON a.id_pet = p.id_pet
                       LEFT JOIN Veterinarios v ON a.id_vet = v.id_vet
                       WHERE a.id_cliente = '$id_cliente_safe'
                       ORDER BY a.data_inicio DESC
                       LIMIT 10";
            $rAgend = DBExecute($link, $qAgend);
            $agendamentos = [];
            if ($rAgend) {
                while ($ag = mysqli_fetch_assoc($rAgend)) {
                    $agendamentos[] = $ag;
                }
            }

            // 4. Se Modo Vet (Pets, Atendimentos e Vacinas)
            $pets = [];
            $atendimentosRecentes = [];
            $carteiraVacinas = [];

            if (AppHelper::isVetMode()) {
                // Pets com histórico de peso e estatísticas
                $qPets = "SELECT * FROM Pets WHERE id_cliente = '$id_cliente_safe' ORDER BY nome ASC";
                $rPets = DBExecute($link, $qPets);
                if ($rPets) {
                    while ($pt = mysqli_fetch_assoc($rPets)) {
                        $idPet = $pt['id_pet'];

                        // 1. Estatísticas de Atendimentos do Pet
                        $qStatAtend = "SELECT COUNT(*) as total_atendimentos, 
                                             MAX(data_atendimento) as ultimo_atendimento
                                      FROM Atendimentos WHERE id_pet = '$idPet'";
                        $rStatAtend = DBExecute($link, $qStatAtend);
                        $statAtend = mysqli_fetch_assoc($rStatAtend);
                        $pt['total_atendimentos'] = (int)($statAtend['total_atendimentos'] ?? 0);
                        $pt['ultimo_atendimento'] = $statAtend['ultimo_atendimento'] ?? null;

                        // Queixa do último atendimento
                        $pt['ultimo_atendimento_queixa'] = null;
                        if (!empty($pt['ultimo_atendimento'])) {
                            $qUltQueixa = "SELECT queixa_principal FROM Atendimentos WHERE id_pet = '$idPet' ORDER BY data_atendimento DESC LIMIT 1";
                            $rUltQueixa = DBExecute($link, $qUltQueixa);
                            if ($rUltQueixa && $rowQ = mysqli_fetch_assoc($rUltQueixa)) {
                                $pt['ultimo_atendimento_queixa'] = $rowQ['queixa_principal'];
                            }
                        }

                        // 2. Histórico de Pesagem (Atendimentos com peso > 0)
                        $qPesoHist = "SELECT DATE_FORMAT(data_atendimento, '%Y-%m-%d') as data, peso 
                                      FROM Atendimentos 
                                      WHERE id_pet = '$idPet' AND peso IS NOT NULL AND peso > 0 
                                      ORDER BY data_atendimento ASC";
                        $rPesoHist = DBExecute($link, $qPesoHist);
                        $pesosHist = [];
                        if ($rPesoHist) {
                            while ($pRow = mysqli_fetch_assoc($rPesoHist)) {
                                $pesosHist[] = [
                                    'data' => $pRow['data'],
                                    'peso' => (float)$pRow['peso']
                                ];
                            }
                        }

                        // Se não houver histórico em Atendimentos mas houver no cadastro do Pet, inclui como Ponto Atual
                        if (empty($pesosHist) && !empty($pt['peso']) && (float)$pt['peso'] > 0) {
                            $pesosHist[] = [
                                'data' => date('Y-m-d'),
                                'peso' => (float)$pt['peso']
                            ];
                        }

                        $pt['historico_peso'] = $pesosHist;

                        $pets[] = $pt;
                    }
                }

                // Atendimentos Recentes
                $qAtendRec = "SELECT a.id_atendimento, a.id_pet, a.data_atendimento, a.queixa_principal, a.diagnostico,
                                     p.nome as pet_nome, v.nome as vet_nome
                              FROM Atendimentos a
                              JOIN Pets p ON a.id_pet = p.id_pet
                              LEFT JOIN Veterinarios v ON a.id_vet = v.id_vet
                              WHERE p.id_cliente = '$id_cliente_safe'
                              ORDER BY a.data_atendimento DESC, a.id_atendimento DESC
                              LIMIT 10";
                $rAtendRec = DBExecute($link, $qAtendRec);
                if ($rAtendRec) {
                    while ($at = mysqli_fetch_assoc($rAtendRec)) {
                        $atendimentosRecentes[] = $at;
                    }
                }

                // Vacinas
                $qVac = "SELECT cv.*, v.nome as vacina_nome, p.nome as pet_nome
                         FROM CarteiraVacinas cv
                         JOIN Vacinas v ON cv.id_vacina = v.id_vacina
                         JOIN Pets p ON cv.id_pet = p.id_pet
                         WHERE p.id_cliente = '$id_cliente_safe'
                         ORDER BY cv.data_vencimento ASC";
                $rVac = DBExecute($link, $qVac);
                if ($rVac) {
                    while ($vc = mysqli_fetch_assoc($rVac)) {
                        $carteiraVacinas[] = $vc;
                    }
                }
            }

            // 4.5. Contratos / Recorrências do Cliente + Documentos Emitidos + Pix Automático
            $recorrencias = [];
            $qRec = "SELECT R.*, S.nome_servico,
                            P.id_pix_recorrencia, P.id_rec as pix_id_rec, P.status as pix_recorrencia_status, P.data_aceite as pix_recorrencia_data_aceite
                     FROM Recorrencias R 
                     JOIN Servicos S ON R.id_servico = S.id_servico 
                     LEFT JOIN PixRecorrencias P ON (R.id_recorrencia = P.id_recorrencia AND P.status = 'APROVADA')
                     WHERE R.id_cliente = '$id_cliente_safe' 
                     ORDER BY R.data_inicio_cobranca DESC";
            $rRec = DBExecute($link, $qRec);
            if ($rRec) {
                while ($rec = mysqli_fetch_assoc($rRec)) {
                    $idRec = $rec['id_recorrencia'];
                    
                    // Fetch linked documents
                    $qDocs = "SELECT d.id_documento_emitido, d.titulo, d.tipo, d.data_emissao 
                              FROM DocumentosEmitidos d 
                              WHERE d.id_recorrencia = '$idRec' 
                              ORDER BY d.data_emissao DESC";
                    $rDocs = DBExecute($link, $qDocs);
                    $docs = [];
                    if ($rDocs) {
                        while ($docRow = mysqli_fetch_assoc($rDocs)) {
                            $docs[] = $docRow;
                        }
                    }
                    $rec['documentos'] = $docs;
                    $recorrencias[] = $rec;
                }
            }

            // 4.6. Pacotes e Saldos de Banho & Tosa do Cliente
            $clientePacotes = [];
            $qPacotes = "SELECT cp.*, p.nome_pacote, p.valor_total, p.is_recorrente, p.icone, p.imagem_url,
                                pt.nome as nome_pet_vinculado, cp.id_pet as pet_vinculado
                         FROM ClientePacotes cp 
                         JOIN Pacotes p ON cp.id_pacote = p.id_pacote 
                         LEFT JOIN Pets pt ON cp.id_pet = pt.id_pet
                         WHERE cp.id_cliente = '$id_cliente_safe' AND cp.status = 'ativo' 
                         ORDER BY cp.data_aquisicao DESC";
            $rPacotes = DBExecute($link, $qPacotes);
            if ($rPacotes) {
                while ($cp = mysqli_fetch_assoc($rPacotes)) {
                    $idCP = (int)$cp['id_cliente_pacote'];
                    $qS = "SELECT cps.*, s.nome_servico, s.duracao_minutos, (cps.qtd_total - cps.qtd_utilizada) as saldo_restante 
                           FROM ClientePacoteSaldos cps 
                           JOIN Servicos s ON cps.id_servico = s.id_servico 
                           WHERE cps.id_cliente_pacote = $idCP";
                    $rS = DBExecute($link, $qS);
                    $saldos = [];
                    if ($rS) {
                        while ($sRow = mysqli_fetch_assoc($rS)) {
                            $saldos[] = $sRow;
                        }
                    }
                    $cp['saldos'] = $saldos;
                    $clientePacotes[] = $cp;
                }
            }

            // 4.7. Status de Banho ao Vivo na Esteira para os Pets do Cliente
            $banhoFilaAoVivo = [];
            $qFilaAoVivo = "SELECT f.*, p.nome as pet_nome, p.porte, p.tipo_pelagem,
                            DATE_FORMAT(f.horario_entrada, '%H:%i') as horario_entrada_fmt
                            FROM BanhoProducaoFila f 
                            JOIN Pets p ON f.id_pet = p.id_pet 
                            WHERE p.id_cliente = '$id_cliente_safe' AND f.etapa != 'finalizado' 
                            ORDER BY f.horario_entrada DESC";
            $rFilaAoVivo = DBExecute($link, $qFilaAoVivo);
            if ($rFilaAoVivo) {
                while ($fRow = mysqli_fetch_assoc($rFilaAoVivo)) {
                    $banhoFilaAoVivo[] = $fRow;
                }
            }

            // 4.8. Serviços disponíveis para agendamento online de Banho & Tosa
            $servicosBanho = [];
            $qServBanho = "SELECT id_servico, nome_servico, duracao_minutos, valor_sugerido, icone_servico 
                           FROM Servicos 
                           WHERE disponivel_banho = 1 OR (disponivel_clinica = 0 AND disponivel_banho = 0) 
                           ORDER BY nome_servico ASC";
            $rServBanho = DBExecute($link, $qServBanho);
            if ($rServBanho) {
                while ($sb = mysqli_fetch_assoc($rServBanho)) {
                    $servicosBanho[] = $sb;
                }
            }

            // 5. System Google Integration Hint
            $googleServiceEmailHint = '';
            $qConf = "SELECT google_service_account_json FROM ConfiguracoesEmissor LIMIT 1";
            $rConf = DBExecute($link, $qConf);
            if ($rConf && $conf = mysqli_fetch_assoc($rConf)) {
                if (!empty($conf['google_service_account_json'])) {
                    $jsonDecrypted = EncryptionHelper::decrypt($conf['google_service_account_json']);
                    if ($jsonDecrypted) {
                        $dataJson = json_decode($jsonDecrypted, true);
                        if (isset($dataJson['client_email'])) {
                            $googleServiceEmailHint = $dataJson['client_email'];
                        }
                    }
                }
            }

            $response['success'] = true;
            $response['data'] = [
                'cliente' => $clienteData,
                'faturas_summary' => [
                    'total_aberto' => $totalAbertoVal,
                    'count_aberto' => $countAberto,
                    'total_pago' => $totalPagoVal,
                    'count_pago' => $countPago,
                    'proxima_pendente' => $proximaFaturaPendente
                ],
                'faturas' => $faturasList,
                'agendamentos' => $agendamentos,
                'pets' => $pets,
                'atendimentos' => $atendimentosRecentes,
                'vacinas' => $carteiraVacinas,
                'recorrencias' => $recorrencias,
                'pacotes' => $clientePacotes,
                'banho_ao_vivo' => $banhoFilaAoVivo,
                'servicos_banho' => $servicosBanho,
                'google_service_email_hint' => $googleServiceEmailHint,
                'is_vet_mode' => AppHelper::isVetMode()
            ];
            break;

        case 'atualizar_dados_cliente':
            $id_cliente = $_SESSION['cliente_id'] ?? '';
            if (empty($id_cliente)) {
                $response['message'] = "Sessão de cliente inválida.";
                break;
            }

            $id_cliente_safe = mysqli_real_escape_string($link, $id_cliente);
            $email = mysqli_real_escape_string($link, $_POST['email'] ?? '');
            $telefone = mysqli_real_escape_string($link, $_POST['telefone'] ?? '');
            $endereco = mysqli_real_escape_string($link, $_POST['endereco'] ?? '');
            $numero = mysqli_real_escape_string($link, $_POST['numero'] ?? '');
            $complemento = mysqli_real_escape_string($link, $_POST['complemento'] ?? '');
            $bairro = mysqli_real_escape_string($link, $_POST['bairro'] ?? '');
            $cep = mysqli_real_escape_string($link, $_POST['cep'] ?? '');
            $uf = mysqli_real_escape_string($link, $_POST['uf'] ?? '');
            $codigo_municipio = mysqli_real_escape_string($link, $_POST['codigo_municipio'] ?? '');
            $google_calendar_id = mysqli_real_escape_string($link, $_POST['google_calendar_id'] ?? '');

            $qUpdate = "UPDATE Clientes SET 
                        email = '$email',
                        telefone = '$telefone',
                        endereco = '$endereco',
                        numero = '$numero',
                        complemento = '$complemento',
                        bairro = '$bairro',
                        cep = '$cep',
                        uf = '$uf',
                        codigo_municipio = '$codigo_municipio',
                        google_calendar_id = '$google_calendar_id'
                        WHERE id_cliente = '$id_cliente_safe'";

            if (DBExecute($link, $qUpdate)) {
                $response['success'] = true;
                $response['message'] = "Dados atualizados com sucesso!";
            } else {
                $response['message'] = "Erro ao atualizar dados: " . mysqli_error($link);
            }
            break;

        case 'cliente_agendar_banho':
            $id_cliente = $_SESSION['cliente_id'] ?? '';
            if (empty($id_cliente)) {
                $response['message'] = "Sessão expirada. Faça login novamente.";
                break;
            }

            $id_cliente_safe = (int)$id_cliente;
            $id_pet = (int)($_POST['id_pet'] ?? 0);
            $id_servico = (int)($_POST['id_servico'] ?? 0);
            $data_inicio = $_POST['data_inicio'] ?? '';
            $obsRaw = trim($_POST['observacoes'] ?? ($_POST['observacoes_estetica'] ?? ''));
            $observacoes = mysqli_real_escape_string($link, $obsRaw);
            $usar_saldo = isset($_POST['usar_saldo_pacote']) && $_POST['usar_saldo_pacote'] == 1;

            if ($id_pet <= 0 || $id_servico <= 0 || empty($data_inicio)) {
                $response['message'] = "Preencha todos os campos obrigatórios (Pet, Serviço e Horário).";
                break;
            }

            // Verify Pet belongs to Client
            $resPet = DBExecute($link, "SELECT p.*, s.duracao_minutos, s.nome_servico 
                                        FROM Pets p 
                                        LEFT JOIN Servicos s ON s.id_servico = $id_servico 
                                        WHERE p.id_pet = $id_pet AND p.id_cliente = $id_cliente_safe");
            if (!$resPet || mysqli_num_rows($resPet) == 0) {
                $response['message'] = "Pet não localizado ou não pertence ao seu cadastro.";
                break;
            }

            $pInfo = mysqli_fetch_assoc($resPet);
            $duracaoBase = (int)($pInfo['duracao_minutos'] ?: 30);
            $porte = $pInfo['porte'] ?: 'P';
            $pelagem = $pInfo['tipo_pelagem'] ?: 'Curto';

            // Multiplier
            $mult = 1.0;
            if ($porte === 'M') $mult = 1.2;
            if ($porte === 'G') $mult = 1.5;
            if ($porte === 'GG') $mult = 2.0;

            $duracaoFinal = (int) round($duracaoBase * $mult);
            if ($pelagem === 'Longo' || $pelagem === 'Dupla Pelagem') {
                $duracaoFinal += 15;
            }

            $dtInicio = new DateTime($data_inicio, new DateTimeZone('America/Sao_Paulo'));
            $dtFim = clone $dtInicio;
            $dtFim->modify("+{$duracaoFinal} minutes");

            $startStr = $dtInicio->format('Y-m-d H:i:s');
            $endStr = $dtFim->format('Y-m-d H:i:s');

            $titulo = mysqli_real_escape_string($link, "Banho/Tosa: " . $pInfo['nome'] . " (" . $pInfo['nome_servico'] . ")");

            // Check if using package balance
            $id_cliente_pacote_val = "NULL";
            if ($usar_saldo) {
                $qPac = "SELECT cp.id_cliente_pacote, cps.id_saldo, cps.qtd_total, cps.qtd_utilizada 
                         FROM ClientePacotes cp 
                         JOIN ClientePacoteSaldos cps ON cp.id_cliente_pacote = cps.id_cliente_pacote 
                         WHERE cp.id_cliente = $id_cliente_safe 
                           AND cp.status = 'ativo' 
                           AND cps.id_servico = $id_servico 
                           AND (cps.qtd_total - cps.qtd_utilizada) > 0 
                         ORDER BY cp.data_aquisicao ASC LIMIT 1";
                $rPac = DBExecute($link, $qPac);
                if ($rPac && $pacRow = mysqli_fetch_assoc($rPac)) {
                    $id_cliente_pacote_val = (int)$pacRow['id_cliente_pacote'];
                    $newUtil = $pacRow['qtd_utilizada'] + 1;
                    $idSaldo = (int)$pacRow['id_saldo'];
                    DBExecute($link, "UPDATE ClientePacoteSaldos SET qtd_utilizada = $newUtil WHERE id_saldo = $idSaldo");
                }
            }

            $statusAgend = 'Agendado';

            $query = "INSERT INTO Agendamentos (id_cliente, id_pet, id_servico, id_cliente_pacote, tipo_agenda, titulo, descricao, data_inicio, data_fim, status) 
                      VALUES ($id_cliente_safe, $id_pet, $id_servico, $id_cliente_pacote_val, 'banho_tosa', '$titulo', '$observacoes', '$startStr', '$endStr', '$statusAgend')";
            if (DBExecute($link, $query)) {
                $newAgendId = mysqli_insert_id($link);

                // Auto enqueue to BanhoProducaoFila
                DBExecute($link, "INSERT INTO BanhoProducaoFila (id_agendamento, id_pet, etapa, horario_entrada, observacoes_estetica) 
                                  VALUES ($newAgendId, $id_pet, 'aguardando', '$startStr', '$observacoes')");

                // Log consumo if package was used
                if ($id_cliente_pacote_val !== "NULL") {
                    DBExecute($link, "INSERT INTO ClientePacoteConsumo (id_cliente_pacote, id_servico, id_pet, id_agendamento, observacao) 
                                      VALUES ($id_cliente_pacote_val, $id_servico, $id_pet, $newAgendId, 'Agendamento Online pelo Tutor')");
                }

                $response['success'] = true;
                $response['message'] = "Agendamento de Banho & Tosa realizado com sucesso!";
            } else {
                $response['message'] = "Erro ao agendar: " . mysqli_error($link);
            }
            break;

        case 'upload_imagem_oracle':
            if (!isset($_FILES['foto']) || $_FILES['foto']['error'] !== UPLOAD_ERR_OK) {
                $response['message'] = "Nenhum arquivo enviado ou erro no upload.";
                break;
            }

            $origName = $_FILES['foto']['name'];
            $tmpPath = $_FILES['foto']['tmp_name'];
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

            if (!in_array($ext, ['jpg', 'jpeg', 'jfif', 'png', 'webp', 'gif'])) {
                $response['message'] = "Apenas imagens (JPG, PNG, WEBP, GIF, JFIF) são permitidas.";
                break;
            }

            // Check Oracle Preauth URL
            $qConf = "SELECT api_oracle_url FROM ConfiguracoesEmissor LIMIT 1";
            $resConf = DBExecute($link, $qConf);
            $urlOracle = '';
            if ($resConf && $rC = mysqli_fetch_assoc($resConf)) {
                $urlOracle = $rC['api_oracle_url'] ?? '';
            }

            if (!empty($urlOracle)) {
                if (substr($urlOracle, -1) !== '/') $urlOracle .= '/';
                $bucketFileName = 'imagens/' . time() . '_' . substr(md5(uniqid()), 0, 8) . '.' . $ext;
                $urlUpload = $urlOracle . $bucketFileName;

                $content = file_get_contents($tmpPath);
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mimeType = $finfo->file($tmpPath);

                $ch = curl_init($urlUpload);
                curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT');
                curl_setopt($ch, CURLOPT_POSTFIELDS, $content);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_HTTPHEADER, [
                    'Content-Type: ' . $mimeType,
                    'Content-Length: ' . strlen($content)
                ]);
                curl_exec($ch);
                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);

                if ($httpCode >= 200 && $httpCode < 300) {
                    $response['success'] = true;
                    $response['url'] = $urlUpload;
                    $response['message'] = "Imagem enviada para o Oracle Cloud com sucesso!";
                    break;
                }
            }

            // Fallback Local Storage
            $uploadDir = __DIR__ . '/uploads/imagens/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }
            $localName = 'img_' . time() . '_' . substr(md5(uniqid()), 0, 8) . '.' . $ext;
            if (move_uploaded_file($tmpPath, $uploadDir . $localName)) {
                $response['success'] = true;
                $response['url'] = 'uploads/imagens/' . $localName;
                $response['message'] = "Imagem salva com sucesso!";
            } else {
                $response['message'] = "Erro ao salvar imagem no servidor.";
            }
            break;

        case 'upload_foto_pet':
            // Permite que o tutor envie foto do pet pelo Portal do Cliente
            $id_cliente = $_SESSION['cliente_id'] ?? '';
            $id_pet_foto = $_POST['id_pet'] ?? '';

            if (empty($id_cliente)) {
                $response['message'] = 'Sessão de cliente inválida.';
                break;
            }
            if (empty($id_pet_foto)) {
                $response['message'] = 'ID do pet não fornecido.';
                break;
            }
            if (!isset($_FILES['foto']) || $_FILES['foto']['error'] !== UPLOAD_ERR_OK) {
                $response['message'] = 'Nenhum arquivo enviado ou erro no upload.';
                break;
            }

            // Valida que o pet pertence ao cliente logado
            $idClienteSafe = mysqli_real_escape_string($link, $id_cliente);
            $idPetSafe = mysqli_real_escape_string($link, $id_pet_foto);
            $qVerifyPet = "SELECT id_pet FROM Pets WHERE id_pet = '$idPetSafe' AND id_cliente = '$idClienteSafe' LIMIT 1";
            $rVerifyPet = DBExecute($link, $qVerifyPet);
            if (!$rVerifyPet || mysqli_num_rows($rVerifyPet) === 0) {
                $response['message'] = 'Pet não encontrado ou acesso negado.';
                break;
            }

            $tmpPath = $_FILES['foto']['tmp_name'];
            $origName = $_FILES['foto']['name'];
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

            if (!in_array($ext, ['jpg', 'jpeg', 'jfif', 'png', 'webp', 'gif'])) {
                $response['message'] = 'Apenas imagens (JPG, PNG, WEBP, GIF, JFIF) são permitidas.';
                break;
            }

            $fotoUrl = '';

            // Tenta Oracle Object Storage
            $qConf = "SELECT api_oracle_url FROM ConfiguracoesEmissor LIMIT 1";
            $resConf = DBExecute($link, $qConf);
            $urlOracle = '';
            if ($resConf && $rC = mysqli_fetch_assoc($resConf)) {
                $urlOracle = $rC['api_oracle_url'] ?? '';
            }

            if (!empty($urlOracle)) {
                if (substr($urlOracle, -1) !== '/') $urlOracle .= '/';
                $bucketFileName = 'pets/pet_' . $idPetSafe . '_' . time() . '_' . substr(md5(uniqid()), 0, 6) . '.' . $ext;
                $urlUpload = $urlOracle . $bucketFileName;

                $content = file_get_contents($tmpPath);
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mimeType = $finfo->file($tmpPath);

                $ch = curl_init($urlUpload);
                curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT');
                curl_setopt($ch, CURLOPT_POSTFIELDS, $content);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_HTTPHEADER, [
                    'Content-Type: ' . $mimeType,
                    'Content-Length: ' . strlen($content)
                ]);
                curl_exec($ch);
                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);

                if ($httpCode >= 200 && $httpCode < 300) {
                    $fotoUrl = $urlUpload;
                }
            }

            // Fallback: armazenamento local
            if (empty($fotoUrl)) {
                $uploadDir = __DIR__ . '/uploads/pets/';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }
                $localName = 'pet_' . $idPetSafe . '_' . time() . '.' . $ext;
                if (move_uploaded_file($tmpPath, $uploadDir . $localName)) {
                    $fotoUrl = 'uploads/pets/' . $localName;
                }
            }

            if (empty($fotoUrl)) {
                $response['message'] = 'Falha ao salvar a foto do pet. Tente novamente.';
                break;
            }

            // Salva a URL na tabela Pets
            $fotoUrlSafe = mysqli_real_escape_string($link, $fotoUrl);
            $qUpdate = "UPDATE Pets SET foto_url = '$fotoUrlSafe' WHERE id_pet = '$idPetSafe' AND id_cliente = '$idClienteSafe'";
            if (DBExecute($link, $qUpdate)) {
                $response['success'] = true;
                $response['url'] = $fotoUrl;
                $response['message'] = 'Foto do pet atualizada com sucesso!';
            } else {
                $response['message'] = 'Erro ao salvar a URL da foto no banco de dados.';
            }
            break;

        case 'upload_foto_cliente':
            // Permite que o cliente envie/atualize sua foto de perfil pelo Portal do Cliente
            $id_cliente = $_SESSION['cliente_id'] ?? '';

            if (empty($id_cliente)) {
                $response['message'] = 'Sessão de cliente inválida.';
                break;
            }
            if (!isset($_FILES['foto']) || $_FILES['foto']['error'] !== UPLOAD_ERR_OK) {
                $response['message'] = 'Nenhum arquivo enviado ou erro no upload.';
                break;
            }

            $idClienteSafe = mysqli_real_escape_string($link, $id_cliente);
            $tmpPath = $_FILES['foto']['tmp_name'];
            $origName = $_FILES['foto']['name'];
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

            if (!in_array($ext, ['jpg', 'jpeg', 'jfif', 'png', 'webp', 'gif'])) {
                $response['message'] = 'Apenas imagens (JPG, PNG, WEBP, GIF, JFIF) são permitidas.';
                break;
            }

            $fotoUrl = '';

            // Tenta Oracle Object Storage
            $qConf = "SELECT api_oracle_url FROM ConfiguracoesEmissor LIMIT 1";
            $resConf = DBExecute($link, $qConf);
            $urlOracle = '';
            if ($resConf && $rC = mysqli_fetch_assoc($resConf)) {
                $urlOracle = $rC['api_oracle_url'] ?? '';
            }

            if (!empty($urlOracle)) {
                if (substr($urlOracle, -1) !== '/') $urlOracle .= '/';
                $bucketFileName = 'clientes/cliente_' . $idClienteSafe . '_' . time() . '_' . substr(md5(uniqid()), 0, 6) . '.' . $ext;
                $urlUpload = $urlOracle . $bucketFileName;

                $content = file_get_contents($tmpPath);
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mimeType = $finfo->file($tmpPath);

                $ch = curl_init($urlUpload);
                curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT');
                curl_setopt($ch, CURLOPT_POSTFIELDS, $content);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_HTTPHEADER, [
                    'Content-Type: ' . $mimeType,
                    'Content-Length: ' . strlen($content)
                ]);
                curl_exec($ch);
                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);

                if ($httpCode >= 200 && $httpCode < 300) {
                    $fotoUrl = $urlUpload;
                }
            }

            // Fallback: armazenamento local
            if (empty($fotoUrl)) {
                $uploadDir = __DIR__ . '/uploads/clientes/';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }
                $localName = 'cliente_' . $idClienteSafe . '_' . time() . '.' . $ext;
                if (move_uploaded_file($tmpPath, $uploadDir . $localName)) {
                    $fotoUrl = 'uploads/clientes/' . $localName;
                }
            }

            if (empty($fotoUrl)) {
                $response['message'] = 'Falha ao salvar a foto de perfil. Tente novamente.';
                break;
            }

            // Salva a URL na tabela Clientes
            $fotoUrlSafe = mysqli_real_escape_string($link, $fotoUrl);
            $qUpdate = "UPDATE Clientes SET foto_url = '$fotoUrlSafe' WHERE id_cliente = '$idClienteSafe'";
            if (DBExecute($link, $qUpdate)) {
                $response['success'] = true;
                $response['url'] = $fotoUrl;
                $response['message'] = 'Foto de perfil atualizada com sucesso!';
            } else {
                $response['message'] = 'Erro ao salvar a URL da foto no banco de dados.';
            }
            break;

        case 'get_atendimento_detalhes_cliente':
            $id_cliente = $_SESSION['cliente_id'] ?? '';
            $id_atendimento = $_POST['id_atendimento'] ?? '';

            if (empty($id_cliente) || empty($id_atendimento)) {
                $response['message'] = "Parâmetros inválidos ou sessão expirada.";
                break;
            }

            $id_cliente_safe = mysqli_real_escape_string($link, $id_cliente);
            $id_atendimento_safe = mysqli_real_escape_string($link, $id_atendimento);

            // 1. Fetch Atendimento and check ownership via Pet -> Cliente
            $qAtend = "SELECT a.*, 
                        p.nome as pet_nome, p.especie as pet_especie, p.raca as pet_raca, p.sexo as pet_sexo, p.peso as pet_peso, p.data_nascimento as pet_nascimento,
                        v.nome as vet_nome, v.crmv as vet_crmv, v.uf_crmv as vet_uf_crmv
                       FROM Atendimentos a
                       JOIN Pets p ON a.id_pet = p.id_pet
                       LEFT JOIN Veterinarios v ON a.id_vet = v.id_vet
                       WHERE a.id_atendimento = '$id_atendimento_safe' AND p.id_cliente = '$id_cliente_safe'";
            $rAtend = DBExecute($link, $qAtend);
            if (!$rAtend || mysqli_num_rows($rAtend) === 0) {
                $response['message'] = "Atendimento não encontrado ou acesso não permitido.";
                break;
            }

            $atendimentoData = mysqli_fetch_assoc($rAtend);

            // 2. Fetch Attached Files
            $qArq = "SELECT arq.id_arquivo, arq.nome_original, arq.url_publica, arq.tamanho_bytes, arq.data_upload
                     FROM Arquivos arq
                     JOIN AtendimentoArquivos aa ON arq.id_arquivo = aa.id_arquivo
                     WHERE aa.id_atendimento = '$id_atendimento_safe'
                     ORDER BY arq.data_upload DESC";
            $rArq = DBExecute($link, $qArq);
            $arquivos = [];
            if ($rArq) {
                while ($ar = mysqli_fetch_assoc($rArq)) {
                    $arquivos[] = $ar;
                }
            }

            // 3. Fetch Prescriptions (Receitas) & Items
            $qRec = "SELECT * FROM Receitas WHERE id_atendimento = '$id_atendimento_safe' ORDER BY data_receita DESC";
            $rRec = DBExecute($link, $qRec);
            $receitas = [];
            if ($rRec) {
                while ($rec = mysqli_fetch_assoc($rRec)) {
                    $idRec = $rec['id_receita'];
                    $qItens = "SELECT * FROM ItensReceita WHERE id_receita = '$idRec' ORDER BY id_item ASC";
                    $rItens = DBExecute($link, $qItens);
                    $itens = [];
                    if ($rItens) {
                        while ($it = mysqli_fetch_assoc($rItens)) {
                            $itens[] = $it;
                        }
                    }
                    $rec['itens'] = $itens;
                    $receitas[] = $rec;
                }
            }

            $response['success'] = true;
            $response['data'] = [
                'atendimento' => $atendimentoData,
                'arquivos' => $arquivos,
                'receitas' => $receitas
            ];
            break;

        default:
            $response['message'] = "Ação inválida.";
            break;

        // --- GESTÃO DE ARQUIVOS (OCI S3) ---

        case 'upload_arquivo_fatura':
            $id_fatura = $_POST['id_fatura'] ?? '';

            // Verifica o upload
            if (empty($id_fatura) || !isset($_FILES['arquivo']) || $_FILES['arquivo']['error'] !== UPLOAD_ERR_OK) {
                $response['message'] = "Fatura ou arquivo inválido.";
                break;
            }

            // Validar tamanho (Max 10MB)
            $maxSize = 10 * 1024 * 1024; // 10MB em bytes
            if ($_FILES['arquivo']['size'] > $maxSize) {
                $response['message'] = "O arquivo excede o tamanho máximo permitido de 10MB.";
                break;
            }

            // Validar tipo de arquivo seguro (opcional, mas recomendado)
            // Aqui permitimos PDF, Imagens, XML, ZIP
            $allowedTypes = ['application/pdf', 'image/jpeg', 'image/png', 'application/xml', 'text/xml', 'application/zip', 'application/x-zip-compressed'];
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mimeType = $finfo->file($_FILES['arquivo']['tmp_name']);

            if (!in_array($mimeType, $allowedTypes)) {
                // $response['message'] = "Tipo de arquivo não permitido ($mimeType).";
                // break; 
                // (Opcional: Descomentar para restringir tipos. O usuário pediu PDF/XML, mas pode querer outros.)
            }

            // Preparar para enviar ao OCI S3
            $nomeOriginal = $_FILES['arquivo']['name'];
            $extensao = pathinfo($nomeOriginal, PATHINFO_EXTENSION);
            // Nome único no bucket: timestamp_idFatura_hash.ext
            $nomeArquivoBucket = time() . '_' . $id_fatura . '_' . substr(md5(uniqid()), 0, 8) . '.' . $extensao;

            // Carregar URL pré-autenticada
            // Carregar URL pré-autenticada do Banco de Dados
            $queryConfig = "SELECT api_oracle_url FROM ConfiguracoesEmissor LIMIT 1";
            $resConfig = DBExecute($link, $queryConfig);
            $rowConfig = mysqli_fetch_assoc($resConfig);

            $urlBucketPreauth = $rowConfig['api_oracle_url'] ?? '';

            if (empty($urlBucketPreauth)) {
                $response['message'] = "URL do bucket Oracle não configurada nas Configurações (Fiscal).";
                break;
            }

            // Garante barra no final
            if (substr($urlBucketPreauth, -1) !== '/') {
                $urlBucketPreauth .= '/';
            }

            // Nome único no bucket com pasta 'arquivos/': arquivos/timestamp_idFatura_hash.ext
            $nomeArquivoBucket = 'arquivos/' . time() . '_' . $id_fatura . '_' . substr(md5(uniqid()), 0, 8) . '.' . $extensao;
            $urlUpload = $urlBucketPreauth . $nomeArquivoBucket;
            $caminhoTemp = $_FILES['arquivo']['tmp_name'];
            $tamanhoBytes = $_FILES['arquivo']['size']; // tamanho correto

            // Ler conteúdo do arquivo para enviar no corpo do PUT
            $conteudoArquivo = file_get_contents($caminhoTemp);

            // Iniciar CURL para PUT
            $ch = curl_init($urlUpload);
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT');
            curl_setopt($ch, CURLOPT_POSTFIELDS, $conteudoArquivo);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Content-Type: ' . $mimeType,
                'Content-Length: ' . strlen($conteudoArquivo)
            ]);

            $resultCurl = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlError = curl_error($ch);
            curl_close($ch);

            // Código 200 ou 201 (Created) geralmente indicam sucesso no PUT
            if ($httpCode >= 200 && $httpCode < 300) {

                // Sucesso no upload, salvar no BD
                $link = DBConnect(); // Assegurar conexão (já deve estar aberta, mas por segurança)
                if (!$link)
                    $link = DBConnect();

                $nomeOriginalSafe = mysqli_real_escape_string($link, $nomeOriginal);
                $urlPublicaSafe = mysqli_real_escape_string($link, $urlUpload);
                $mimeTypeSafe = mysqli_real_escape_string($link, $mimeType);

                // 1. Inserir em Arquivos
                $queryArquivo = "INSERT INTO Arquivos (nome_original, url_publica, tamanho_bytes, tipo_mime) 
                                 VALUES ('$nomeOriginalSafe', '$urlPublicaSafe', '$tamanhoBytes', '$mimeTypeSafe')";

                if (DBExecute($link, $queryArquivo)) {
                    $idArquivo = mysqli_insert_id($link);

                    // 2. Vincular na Fatura
                    $idFaturaSafe = mysqli_real_escape_string($link, $id_fatura);
                    $queryVinculo = "INSERT INTO FaturaArquivos (id_fatura, id_arquivo) VALUES ('$idFaturaSafe', '$idArquivo')";

                    if (DBExecute($link, $queryVinculo)) {
                        $response['success'] = true;
                        $response['message'] = "Arquivo anexado com sucesso!";
                    } else {
                        $response['message'] = "Arquivo enviado, mas erro ao vincular na fatura: " . mysqli_error($link);
                    }
                } else {
                    $response['message'] = "Arquivo enviado, mas erro ao salvar metadados: " . mysqli_error($link);
                }

            } else {
                $response['message'] = "Erro ao enviar arquivo para nuvem. HTTP Code: $httpCode. Curl Error: $curlError";
            }
            break;

        case 'get_fatura_arquivos':
            $id_fatura = $_POST['id_fatura'] ?? '';
            if (empty($id_fatura)) {
                $response['message'] = "ID da fatura obrigatório.";
            } else {
                $id_fatura = mysqli_real_escape_string($link, $id_fatura);
                $query = "SELECT A.id_arquivo, A.nome_original, A.url_publica, A.tamanho_bytes, A.data_upload 
                          FROM Arquivos A
                          JOIN FaturaArquivos FA ON A.id_arquivo = FA.id_arquivo
                          WHERE FA.id_fatura = '$id_fatura'
                          ORDER BY A.data_upload DESC";

                $result = DBExecute($link, $query);
                $arquivos = [];
                if ($result) {
                    while ($row = mysqli_fetch_assoc($result)) {
                        $arquivos[] = $row;
                    }
                    $response['success'] = true;
                    $response['data'] = $arquivos;
                } else {
                    $response['message'] = "Erro ao buscar arquivos: " . mysqli_error($link);
                }
            }
            break;

        case 'preview_nfse_data':
            $id_fatura = $_POST['id_fatura'] ?? '';
            $calcData = AppHelper::calculateNfseData($link, $id_fatura);

            if ($calcData['success']) {
                $response['success'] = true;
                $response['data'] = [
                    'tomador' => $calcData['tomador'],
                    'discriminacao' => $calcData['discriminacao'],
                    'tax_settings' => $calcData['tax_settings'],
                    'total_servicos' => $calcData['total_servicos'],
                    'validation_errors' => $calcData['validation_errors'],
                    'conformidade_fiscal' => $calcData['conformidade_fiscal'] ?? null,
                    'ambiente' => $calcData['ambiente']
                ];
            } else {
                $response['message'] = $calcData['message'];
            }
            break;

        case 'gerar_nfse':
            require_once __DIR__ . '/modules/Fiscal/bootstrap.php';

            $id_fatura = $_POST['id_fatura'] ?? '';
            if (empty($id_fatura)) {
                $response['message'] = "ID Fatura obrigatório";
                break;
            }

            // Verifica provedor ativo nas configurações
            $resConfProv = DBExecute($link, "SELECT * FROM ConfiguracoesEmissor LIMIT 1");
            $configEmissor = $resConfProv ? mysqli_fetch_assoc($resConfProv) : null;
            $activeProvider = $configEmissor['nfse_provider'] ?? 'nacional';

            if ($activeProvider === 'nacional' || $activeProvider === 'sefin_nacional' || $activeProvider === 'nacional_rest') {
                try {
                    $nfseService = new \Dinovatech\Modules\Fiscal\Services\NfseService($link);
                    $userId = $_SESSION['usuario_id'] ?? null;
                    $emissionRes = $nfseService->emitirPorFatura((int)$id_fatura, $userId);

                    if ($emissionRes->isSuccess()) {
                        $response['success'] = true;
                        $notaLabel = !empty($emissionRes->numeroNota) ? " (NFS-e Nº {$emissionRes->numeroNota})" : "";
                        $response['message'] = "NFS-e Nacional Gerada com Sucesso!{$notaLabel}";
                        $response['chave_nfse'] = $emissionRes->chaveNfse;
                        $response['url_pdf'] = $emissionRes->urlVisualizacao;
                    } else {
                        $response['success'] = false;
                        $response['message'] = $emissionRes->message;
                        $response['details'] = $emissionRes->details;
                        $vDados = ($configEmissor['ambiente_padrao'] ?? 'homologacao') === 'producao' ? '1.01' : '1.00';
                        $response['debug_xml'] = $emissionRes->xmlEnvio;
                        $response['debug_cabecalho'] = "<cabecalho versao=\"{$vDados}\" xmlns=\"http://www.sped.fazenda.gov.br/nfse\"><versaoDados>{$vDados}</versaoDados></cabecalho>";
                        $response['debug_envelope'] = $emissionRes->envelopeEnvio;
                        $retornoStr = $emissionRes->xmlRetorno ?: '';
                        if (!mb_check_encoding($retornoStr, 'UTF-8')) {
                            $retornoStr = mb_convert_encoding($retornoStr, 'UTF-8', 'ISO-8859-1, Windows-1252');
                        }
                        $response['debug_retorno'] = $retornoStr;
                    }
                } catch (\Throwable $e) {
                    $response['success'] = false;
                    $response['message'] = "Erro na emissão Nacional: " . $e->getMessage();
                    $response['details'] = "Arquivo: " . $e->getFile() . " (Linha " . $e->getLine() . ")\n" . $e->getTraceAsString();
                }
                break;
            }

            // FLUXO LEGADO ABRASF 2.04 (Preservado intacto para operação contínua)
            require_once '../nfse_test/api.php';

            // 1. Calculate Data via Helper
            $calcData = AppHelper::calculateNfseData($link, $id_fatura);
            if (!$calcData['success']) {
                $response['message'] = $calcData['message'];
                break;
            }

            $fatura = $calcData['fatura'];
            $config = $calcData['config'];
            $taxSettings = $calcData['tax_settings'];
            $discriminacaoFinal = $calcData['discriminacao'];
            $tomadorData = $calcData['tomador'];
            $totalServicos = $calcData['total_servicos'];
            $ambiente = $calcData['ambiente'];

            // Check Validations
            if (!empty($calcData['validation_errors'])) {
                $response['success'] = false;
                $response['message'] = "Erro de Validação: Complete o cadastro do cliente.";
                $response['details'] = "Campos obrigatórios faltando: " . implode(", ", $calcData['validation_errors']);
                break;
            }

            $hasCert = !empty($config['certificado_pfx_base64']) || !empty($config['caminho_certificado']);
            if (!$hasCert) {
                $response['message'] = "Certificado não configurado";
                break;
            }

            // Decrypt Certificate Password
            if (!empty($config['senha_certificado'])) {
                try {
                    $decrypted = EncryptionHelper::decrypt($config['senha_certificado']);
                    if ($decrypted) {
                        $config['senha_certificado'] = $decrypted;
                    }
                } catch (Exception $e) {
                }
            }

            // RPS Number
            $nextRps = ($ambiente == 'producao') ? $config['ultimo_rps_producao'] + 1 : $config['ultimo_rps_homologacao'] + 1;

            $inputApi = [
                'cnpj' => $config['cnpj'],
                'im' => $config['inscricao_municipal'],
                'ie' => $config['inscricao_estadual'] ?? '',
                'numero_rps' => $nextRps,
                'serie_rps' => $config['serie_rps'],
                'tipo_rps' => '1',
                'valor' => number_format($totalServicos, 2, '.', ''),
                'iss_retido' => $taxSettings['iss_retido'] ? '1' : '2',
                'aliquota' => $taxSettings['aliquota_iss'],
                'discriminacao' => $discriminacaoFinal,
                'codigo_cnae' => $taxSettings['codigo_cnae'],
                'codigo_nbs' => $taxSettings['codigo_nbs'],
                'item_lista' => $taxSettings['item_lista_servico'],
                'codigo_tributacao' => $taxSettings['codigo_tributacao_municipio'],
                'regime_tributario' => $config['regime_tributario'],
                'optante_simples' => ($config['optante_simples'] == '1') ? '1' : '2',
                'tomador' => $tomadorData
            ];

            // 5. Build XML
            if (!function_exists('buildGerarNfseXml')) {
                $response['message'] = "Erro interno: Biblioteca NFSe não carregada.";
                break;
            }
            $xmlData = buildGerarNfseXml($inputApi);

            // 6. Load Cert
            $pfxContent = null;
            if (!empty($config['certificado_pfx_base64'])) {
                $pfxContent = base64_decode($config['certificado_pfx_base64']);
            } elseif (!empty($config['caminho_certificado'])) {
                $pfxPath = $config['caminho_certificado'];
                $finalPfxPath = null;
                if (file_exists($pfxPath)) {
                    $finalPfxPath = $pfxPath;
                } elseif (file_exists(__DIR__ . '/' . $pfxPath)) {
                    $finalPfxPath = __DIR__ . '/' . $pfxPath;
                } elseif (file_exists(__DIR__ . '/../' . $pfxPath)) {
                    $finalPfxPath = __DIR__ . '/../' . $pfxPath;
                }
                if ($finalPfxPath) {
                    $pfxContent = file_get_contents($finalPfxPath);
                }
            }

            if (!$pfxContent) {
                $response['message'] = "Arquivo do Certificado PFX não encontrado.";
                break;
            }

            $certs = [];
            if (!openssl_pkcs12_read($pfxContent, $certs, $config['senha_certificado'])) {
                $response['message'] = "Senha do certificado incorreta ou PFX inválido.";
                break;
            }

            // 7. Sign
            $xmlSigned = assinarRoot($xmlData['root'], $certs, "", 'support_combo');

            // 8. Send
            $endpoint = ($ambiente == 'producao')
                ? 'https://df.issnetonline.com.br/webservicenfse204/nfse.asmx'
                : 'https://www.issnetonline.com.br/homologaabrasf/webservicenfse204/nfse.asmx';

            $resultSoap = sendSoap($xmlSigned, $endpoint, $certs, 'support_combo', 'gerar', true);
            $responseSoap = $resultSoap['response_body'] ?? '';

            // 9. Process Response
            $status = 'Erro';
            if (strpos($responseSoap, '<Numero>') !== false && (strpos($responseSoap, '<CompNfse>') !== false || strpos($responseSoap, '<Nfse>') !== false || strpos($responseSoap, '<InfNfse>') !== false)) {
                $status = 'concluido';
            } elseif (strpos($responseSoap, '<ListaMensagemRetorno>') === false && strpos($responseSoap, '<Fault>') === false && !empty($responseSoap)) {
                // Potential raw success
            }

            // AUTO-RECUPERAÇÃO / DOUBLE CHECK IMEDIATO:
            // Se o retorno inicial não confirmou a emissão (ex: erro genérico, RPS já informado, timeout),
            // consultamos o RPS recém-enviado para checar se a nota foi de fato gerada na prefeitura.
            if ($status !== 'concluido') {
                try {
                    $inputCheck = [
                        'cnpj' => $config['cnpj'],
                        'im' => $config['inscricao_municipal'],
                        'numero_rps' => $nextRps,
                        'serie_rps' => $config['serie_rps'],
                        'tipo_rps' => '1'
                    ];
                    $xmlCheck = buildConsultarNfseRpsXml($inputCheck);
                    $rootCheck = $xmlCheck['root'];
                    if (!empty($xmlCheck['id'])) {
                        $rootCheck = str_replace(' Id="' . $xmlCheck['id'] . '"', '', $rootCheck);
                    }
                    $signedCheck = assinarRoot($rootCheck, $certs, "", 'support_combo');
                    $resCheck = sendSoap($signedCheck, $endpoint, $certs, 'support_combo', 'consultar_rps', true);
                    $bodyCheck = $resCheck['response_body'] ?? '';

                    if (strpos($bodyCheck, '<Numero>') !== false && (strpos($bodyCheck, '<CompNfse>') !== false || strpos($bodyCheck, '<Nfse>') !== false || strpos($bodyCheck, '<InfNfse>') !== false)) {
                        $status = 'concluido';
                        $responseSoap = $bodyCheck; // Adota o retorno confirmado da consulta
                    }
                } catch (Exception $e) {
                    // Prossegue com o fluxo normal
                }
            }

            // Extrair campos da nota caso concluído
            $numero_nota_val = '';
            $codigo_verificacao_val = '';
            $url_pdf_val = '';
            if ($status === 'concluido') {
                if (preg_match('/<Numero>(.*?)<\/Numero>/', $responseSoap, $m)) {
                    $numero_nota_val = trim($m[1]);
                }
                if (preg_match('/<CodigoVerificacao>(.*?)<\/CodigoVerificacao>/', $responseSoap, $m)) {
                    $codigo_verificacao_val = trim($m[1]);
                }

                // Tenta consultar URL do PDF imediatamente
                try {
                    $inputUrl = [
                        'cnpj' => $config['cnpj'],
                        'im' => $config['inscricao_municipal'],
                        'numero_nota' => $numero_nota_val ?: '0',
                        'numero_rps' => $nextRps,
                        'serie_rps' => $config['serie_rps'],
                        'tipo_rps' => '1'
                    ];
                    $xmlUrl = buildConsultarUrlNfseXml($inputUrl);
                    $rootUrl = $xmlUrl['root'];
                    if (!empty($xmlUrl['id'])) {
                        $rootUrl = str_replace(' Id="' . $xmlUrl['id'] . '"', '', $rootUrl);
                    }
                    $signedUrl = assinarRoot($rootUrl, $certs, "", 'support_combo');
                    $resUrl = sendSoap($signedUrl, $endpoint, $certs, 'support_combo', 'consultar_url', true);
                    $bodyUrl = $resUrl['response_body'] ?? '';
                    if (preg_match('/<UrlVisualizacaoNfse>(.*?)<\/UrlVisualizacaoNfse>/', $bodyUrl, $mU) ||
                        preg_match('/<Url>(.*?)<\/Url>/', $bodyUrl, $mU) ||
                        preg_match('/<UrlNfse>(.*?)<\/UrlNfse>/', $bodyUrl, $mU)) {
                        $url_pdf_val = htmlspecialchars_decode(trim($mU[1]));
                    }
                } catch (Exception $e) {
                }
            }

            $xml_envio_esc = mysqli_real_escape_string($link, $xmlSigned);
            $xml_retorno_esc = mysqli_real_escape_string($link, $responseSoap);
            $num_nota_esc = mysqli_real_escape_string($link, $numero_nota_val);
            $cod_verif_esc = mysqli_real_escape_string($link, $codigo_verificacao_val);
            $url_pdf_esc = mysqli_real_escape_string($link, $url_pdf_val);

            // Prepare snapshot data
            $valor_servico = number_format($totalServicos, 2, '.', '');
            $aliquota = $taxSettings['aliquota_iss'] ?: '0.00';
            $iss_retido_val = ($taxSettings['iss_retido'] == '1') ? 1 : 0;

            $item_lista = $taxSettings['item_lista_servico'];
            $discriminacao_esc = mysqli_real_escape_string($link, $discriminacaoFinal);

            $queryLog = "INSERT INTO NfseEmissoes (
                id_fatura, numero_rps, serie_rps, numero_nota, codigo_verificacao, ambiente, 
                valor_servico, aliquota_iss, iss_retido, item_lista_servico, discriminacao,
                url_pdf, xml_envio, xml_retorno, status, data_emissao
            ) VALUES (
                '$id_fatura', '$nextRps', '{$config['serie_rps']}', '$num_nota_esc', '$cod_verif_esc', '$ambiente', 
                '$valor_servico', '$aliquota', '$iss_retido_val', '$item_lista', '$discriminacao_esc',
                '$url_pdf_esc', '$xml_envio_esc', '$xml_retorno_esc', '$status', NOW()
            )";
            $insertResult = DBExecute($link, $queryLog);

            if (!$insertResult) {
                $response['success'] = false;
                $response['message'] = "Erro CRÍTICO no Banco de Dados: " . mysqli_error($link);
                break;
            }

            if ($status == 'concluido') {
                if ($ambiente == 'producao') {
                    DBExecute($link, "UPDATE ConfiguracoesEmissor SET ultimo_rps_producao=$nextRps WHERE id_config={$config['id_config']}");
                } else {
                    DBExecute($link, "UPDATE ConfiguracoesEmissor SET ultimo_rps_homologacao=$nextRps WHERE id_config={$config['id_config']}");
                }

                // Atualiza data_emissao_nfse e possui_nfse na Fatura (com fallback resiliente)
                $resFaturaNfse = @DBExecute($link, "UPDATE Faturas SET data_emissao_nfse = NOW(), possui_nfse = 1 WHERE id_fatura = '$id_fatura'");
                if (!$resFaturaNfse) {
                    @DBExecute($link, "UPDATE Faturas SET possui_nfse = 1 WHERE id_fatura = '$id_fatura'");
                }

                $response['success'] = true;
                $notaLabel = !empty($numero_nota_val) ? " (NFS-e Nº $numero_nota_val)" : "";
                $response['message'] = "NFS-e Gerada/Confirmada com Sucesso! RPS $nextRps$notaLabel";
            } else {
                $response['success'] = false;
                $response['message'] = "Erro ao gerar NFS-e / Recusada.";
                $details = "";
                if (preg_match_all('/<Mensagem>(.*?)<\/Mensagem>/', $responseSoap, $matches)) {
                    $details = implode("\n", $matches[1]);
                } elseif (preg_match('/<Fault>(.*?)<\/Fault>/s', $responseSoap, $matches)) {
                    $details = strip_tags($matches[1]);
                }
                if (empty($details)) {
                    $details = "Arquivo em desacordo com o XML Schema.";
                }
                $response['details'] = $details;
                $response['debug_xml'] = $xmlSigned;
                $response['debug_input'] = $inputApi;
            }
            break;

        case 'sincronizar_rps_iss':
            require_once '../nfse_test/api.php';

            $resConf = DBExecute($link, "SELECT * FROM ConfiguracoesEmissor LIMIT 1");
            $config = mysqli_fetch_assoc($resConf);
            if (!$config) {
                $response['success'] = false;
                $response['message'] = "Configurações do emissor não encontradas.";
                break;
            }

            $hasCert = !empty($config['certificado_pfx_base64']) || !empty($config['caminho_certificado']);
            if (!$hasCert) {
                $response['success'] = false;
                $response['message'] = "Certificado digital não configurado.";
                break;
            }

            if (!empty($config['senha_certificado'])) {
                try {
                    $decrypted = EncryptionHelper::decrypt($config['senha_certificado']);
                    if ($decrypted) {
                        $config['senha_certificado'] = $decrypted;
                    }
                } catch (Exception $e) {
                }
            }

            $pfxContent = null;
            if (!empty($config['certificado_pfx_base64'])) {
                $pfxContent = base64_decode($config['certificado_pfx_base64']);
            } elseif (!empty($config['caminho_certificado'])) {
                $pfxPath = $config['caminho_certificado'];
                $finalPfxPath = null;
                if (file_exists($pfxPath)) {
                    $finalPfxPath = $pfxPath;
                } elseif (file_exists(__DIR__ . '/' . $pfxPath)) {
                    $finalPfxPath = __DIR__ . '/' . $pfxPath;
                } elseif (file_exists(__DIR__ . '/../' . $pfxPath)) {
                    $finalPfxPath = __DIR__ . '/../' . $pfxPath;
                }
                if ($finalPfxPath) {
                    $pfxContent = file_get_contents($finalPfxPath);
                }
            }

            if (!$pfxContent) {
                $response['success'] = false;
                $response['message'] = "Arquivo do Certificado PFX não encontrado.";
                break;
            }

            $certs = [];
            if (!openssl_pkcs12_read($pfxContent, $certs, $config['senha_certificado'])) {
                $response['success'] = false;
                $response['message'] = "Senha do certificado incorreta ou PFX inválido.";
                break;
            }

            $ambiente = $config['ambiente_emissao'] ?? 'producao';
            $endpoint = ($ambiente == 'producao')
                ? 'https://df.issnetonline.com.br/webservicenfse204/nfse.asmx'
                : 'https://www.issnetonline.com.br/homologaabrasf/webservicenfse204/nfse.asmx';

            $ultimoRpsEncontrado = null;
            $origemIdentificacao = '';

            // Piso de segurança: o último RPS salvo no banco local para o ambiente
            $rpsAtualConfig = ($ambiente == 'producao') ? (int)($config['ultimo_rps_producao'] ?? 0) : (int)($config['ultimo_rps_homologacao'] ?? 0);
            $resMaxLocal = DBExecute($link, "SELECT MAX(numero_rps) as max_rps FROM NfseEmissoes WHERE ambiente = '$ambiente' AND (status = 'concluido' OR status = 'processando')");
            $maxLocalRow = mysqli_fetch_assoc($resMaxLocal);
            $maxRpsLocal = (int)($maxLocalRow['max_rps'] ?? 0);
            $pisoSeguro = max($rpsAtualConfig, $maxRpsLocal);

            // 1. Sondagem progressiva: testa se os RPSs seguintes ao piso seguro existem na prefeitura
            // Testa até +5 RPSs à frente do piso seguro para verificar se houve emissão direta no portal
            $maiorRpsConfirmado = $pisoSeguro;
            $startTest = max(1, $pisoSeguro);
            for ($testRps = $startTest; $testRps <= $startTest + 10; $testRps++) {
                try {
                    $inputCheck = [
                        'cnpj' => $config['cnpj'],
                        'im' => $config['inscricao_municipal'],
                        'numero_rps' => $testRps,
                        'serie_rps' => $config['serie_rps'] ?? '3',
                        'tipo_rps' => '1'
                    ];
                    $xmlCheck = buildConsultarNfseRpsXml($inputCheck);
                    $rootCheck = $xmlCheck['root'];
                    if (!empty($xmlCheck['id'])) {
                        $rootCheck = str_replace(' Id="' . $xmlCheck['id'] . '"', '', $rootCheck);
                    }
                    $signedCheck = assinarRoot($rootCheck, $certs, "", 'support_combo');
                    $resCheck = sendSoap($signedCheck, $endpoint, $certs, 'support_combo', 'consultar_rps', true);
                    $bodyCheck = $resCheck['response_body'] ?? '';

                    if (strpos($bodyCheck, '<Numero>') !== false && (strpos($bodyCheck, '<CompNfse>') !== false || strpos($bodyCheck, '<Nfse>') !== false || strpos($bodyCheck, '<InfNfse>') !== false)) {
                        $maiorRpsConfirmado = $testRps;
                        $origemIdentificacao = "ConsultarNfsePorRps (RPS $testRps confirmado no ISS)";
                    }
                } catch (Exception $e) {
                }
            }

            $ultimoRpsEncontrado = max($pisoSeguro, $maiorRpsConfirmado);
            if (empty($origemIdentificacao)) {
                $origemIdentificacao = "Base local segura (RPS $ultimoRpsEncontrado)";
            }

            // Atualiza no banco de dados
            if ($ambiente == 'producao') {
                DBExecute($link, "UPDATE ConfiguracoesEmissor SET ultimo_rps_producao = $ultimoRpsEncontrado WHERE id_config = {$config['id_config']}");
                $config['ultimo_rps_producao'] = $ultimoRpsEncontrado;
            } else {
                DBExecute($link, "UPDATE ConfiguracoesEmissor SET ultimo_rps_homologacao = $ultimoRpsEncontrado WHERE id_config = {$config['id_config']}");
                $config['ultimo_rps_homologacao'] = $ultimoRpsEncontrado;
            }

            $response['success'] = true;
            $response['message'] = "Sequência verificada com sucesso! Último RPS confirmado: $ultimoRpsEncontrado.";
            $response['data'] = [
                'ultimo_rps_producao' => $config['ultimo_rps_producao'],
                'ultimo_rps_homologacao' => $config['ultimo_rps_homologacao'],
                'ambiente' => $ambiente,
                'origem' => $origemIdentificacao
            ];
            break;

        case 'excluir_arquivo_fatura':
            $id_arquivo = $_POST['id_arquivo'] ?? '';
            $id_fatura = $_POST['id_fatura'] ?? ''; // Para validação extra de segurança, se desejar

            if (empty($id_arquivo)) {
                $response['message'] = "ID do arquivo obrigatório.";
            } else {
                $id_arquivo = mysqli_real_escape_string($link, $id_arquivo);

                // Excluir apenas o vínculo ou o arquivo todo?
                // Como um arquivo pode (teoricamente) ser usado em outros lugares no futuro, 
                // mas aqui é 1:1 na prática, vamos remover o arquivo da tabela Arquivos também.
                // O ON DELETE CASCADE na FK cuidará do vínculo.

                // Nota: Não estamos deletando do Bucket S3 pq a URL pré-autenticada pode não ter permissão DELETE
                // e não temos SDK configurado, apenas URL mágica.

                $query = "DELETE FROM Arquivos WHERE id_arquivo = '$id_arquivo'";

                if (DBExecute($link, $query)) {
                    $response['success'] = true;
                    $response['message'] = "Arquivo desvinculado com sucesso!";
                } else {
                    $response['message'] = "Erro ao excluir arquivo: " . mysqli_error($link);
                }
            }
            break;

        case 'excluir_fatura':
            $id_fatura = $_POST['id_fatura'] ?? '';
            if (empty($id_fatura)) {
                $response['message'] = "ID da fatura é obrigatório.";
                break;
            }

            $id_safe = mysqli_real_escape_string($link, $id_fatura);

            // 1. Busca a fatura para verificar existência e status
            $qFatura = "SELECT status, id_cliente FROM Faturas WHERE id_fatura = '$id_safe'";
            $rFatura = DBExecute($link, $qFatura);
            if (!$rFatura || mysqli_num_rows($rFatura) === 0) {
                $response['message'] = "Fatura não encontrada.";
                break;
            }

            $faturaData = mysqli_fetch_assoc($rFatura);
            if ($faturaData['status'] === 'Liquidada') {
                $response['message'] = "Faturas já liquidadas não podem ser excluídas.";
                break;
            }

            $id_cliente = $faturaData['id_cliente'];

            // 2. Limpeza de Arquivos vinculados (busca id_arquivo em FaturaArquivos)
            $qArquivos = "SELECT id_arquivo FROM FaturaArquivos WHERE id_fatura = '$id_safe'";
            $rArquivos = DBExecute($link, $qArquivos);
            $arquivosIds = [];
            if ($rArquivos) {
                while ($rowArq = mysqli_fetch_assoc($rArquivos)) {
                    $arquivosIds[] = "'" . mysqli_real_escape_string($link, $rowArq['id_arquivo']) . "'";
                }
            }

            // Exclui vínculos e arquivos órfãos
            DBExecute($link, "DELETE FROM FaturaArquivos WHERE id_fatura = '$id_safe'");
            if (!empty($arquivosIds)) {
                $idsList = implode(',', $arquivosIds);
                DBExecute($link, "DELETE FROM Arquivos WHERE id_arquivo IN ($idsList) AND id_arquivo NOT IN (SELECT id_arquivo FROM AtendimentoArquivos)");
            }

            // 3. Exclui registros das demais tabelas relacionais
            DBExecute($link, "DELETE FROM ItensFatura WHERE id_fatura = '$id_safe'");
            DBExecute($link, "DELETE FROM Pagamentos WHERE id_fatura = '$id_safe'");
            DBExecute($link, "DELETE FROM NfseEmissoes WHERE id_fatura = '$id_safe'");
            DBExecute($link, "DELETE FROM nf_contadev_sync WHERE id_fatura = '$id_safe'");
            DBExecute($link, "DELETE FROM contadev_logs WHERE id_fatura = '$id_safe'");

            // 4. Exclui a fatura principal
            if (DBExecute($link, "DELETE FROM Faturas WHERE id_fatura = '$id_safe'")) {
                $response['success'] = true;
                $response['message'] = "Fatura excluída com sucesso!";
                $response['id_cliente'] = $id_cliente;
            } else {
                $response['message'] = "Erro ao excluir fatura: " . mysqli_error($link);
            }
            break;





        case 'consultar_url_nfse':
            $id_emissao = $_POST['id_emissao'];
            $res = DBExecute($link, "SELECT * FROM NfseEmissoes WHERE id_emissao = '$id_emissao'");
            $emissao = mysqli_fetch_assoc($res);
            if (!$emissao) {
                $response['success'] = false;
                $response['message'] = 'Emissão não encontrada';
                break;
            }

            $resConf = DBExecute($link, "SELECT * FROM ConfiguracoesEmissor LIMIT 1");
            $config = mysqli_fetch_assoc($resConf);

            $pfxContent = null;
            if (!empty($config['certificado_pfx_base64'])) {
                $pfxContent = base64_decode($config['certificado_pfx_base64']);
            } elseif (!empty($config['caminho_certificado'])) {
                $pfxPath = $config['caminho_certificado'];
                $finalPfxPath = null;
                if (file_exists($pfxPath)) {
                    $finalPfxPath = $pfxPath;
                } elseif (file_exists(__DIR__ . '/' . $pfxPath)) {
                    $finalPfxPath = __DIR__ . '/' . $pfxPath;
                } elseif (file_exists(__DIR__ . '/../' . $pfxPath)) {
                    $finalPfxPath = __DIR__ . '/../' . $pfxPath;
                }
                if ($finalPfxPath) {
                    $pfxContent = file_get_contents($finalPfxPath);
                }
            }

            if (!$pfxContent) {
                $response['message'] = "Certificado não encontrado.";
                break;
            }

            $certs = [];

            // Decrypt Password
            $senhaDecrypted = null;
            try {
                $senhaDecrypted = \EncryptionHelper::decrypt($config['senha_certificado']);
            } catch (Exception $e) {
                // Ignore error, try raw
            }

            // Attempt 1: Decrypted
            $status = false;
            if ($senhaDecrypted) {
                $status = openssl_pkcs12_read($pfxContent, $certs, $senhaDecrypted);
            }

            // Attempt 2: Raw (Fallback)
            if (!$status) {
                $status = openssl_pkcs12_read($pfxContent, $certs, $config['senha_certificado']);
            }

            // Se for Padrão Nacional (SPED), usa o NacionalProvider
            $isNacional = (!empty($emissao['codigo_verificacao']) && strpos($emissao['codigo_verificacao'], 'NFS') === 0)
                || (is_numeric($emissao['serie_rps'] ?? ''))
                || (strpos($emissao['xml_retorno'] ?? '', 'http://www.sped.fazenda.gov.br/nfse') !== false);

            if ($isNacional) {
                try {
                    $nfseService = new \Dinovatech\Modules\Fiscal\Services\NfseService($link);
                    $provider = $nfseService->getActiveProvider();
                    $urlRes = $provider->consultarUrl(
                        $emissao['numero_nota'] ?: '0',
                        $emissao['serie_rps'] ?? null,
                        (int)($emissao['numero_rps'] ?? 0)
                    );
                    $urlFinal = null;
                    if ($urlRes->success && !empty($urlRes->urlVisualizacao)) {
                        $urlFinal = $urlRes->urlVisualizacao;
                    } elseif (!empty($emissao['codigo_verificacao']) && strpos($emissao['codigo_verificacao'], 'NFS') === 0) {
                        $cleanChave = preg_replace('/^NFS/i', '', trim($emissao['codigo_verificacao']));
                        $urlFinal = "https://www.nfse.gov.br/EmissorNacional/Notas/Visualizar/Index/{$cleanChave}";
                    }

                    if (!empty($urlFinal)) {
                        $url_esc = mysqli_real_escape_string($link, $urlFinal);
                        DBExecute($link, "UPDATE NfseEmissoes SET url_pdf = '$url_esc' WHERE id_emissao = '$id_emissao'");
                        $response['success'] = true;
                        $response['message'] = "URL da NFS-e Nacional vinculada com sucesso!";
                        $response['url'] = $urlFinal;
                    } else {
                        $response['success'] = false;
                        $response['message'] = $urlRes->message ?: 'URL da NFS-e Nacional não localizada no servidor.';
                    }
                } catch (\Throwable $exNac) {
                    $response['success'] = false;
                    $response['message'] = "Erro ao consultar URL Nacional: " . $exNac->getMessage();
                }
                echo json_encode($response);
                exit;
            }

            // Define function to perform request
            $performConsultarUrl = function ($useRpsOnly) use ($config, $emissao, $certs) {
                // Input
                $inputApi = [
                    'cnpj' => $config['cnpj'],
                    'im' => $config['inscricao_municipal'],
                    // If useRpsOnly is true, we force numero_nota to be empty/0 so it falls back to RPS
                    'numero_nota' => $useRpsOnly ? '0' : ($emissao['numero_nota'] ?: '0'),
                    'numero_rps' => $emissao['numero_rps'],
                    'serie_rps' => $emissao['serie_rps'] ?? '8',
                    'tipo_rps' => $emissao['tipo_rps'] ?? '1'
                ];

                if (!function_exists('buildConsultarUrlNfseXml')) {
                    require_once '../nfse_test/api.php';
                }

                $xmlComponents = buildConsultarUrlNfseXml($inputApi);
                $rootXml = $xmlComponents['root'];
                $rootId = $xmlComponents['id'];

                $variation = 'support_combo';
                $uriRef = "#" . $rootId;

                if ($variation === 'support_combo') {
                    $uriRef = "";
                    if (!empty($rootId)) {
                        $rootXml = str_replace(' Id="' . $rootId . '"', '', $rootXml);
                    }
                }

                $finalXml = assinarRoot($rootXml, $certs, $uriRef, $variation);

                $endpoint = ($emissao['ambiente'] == 'producao')
                    ? 'https://df.issnetonline.com.br/webservicenfse204/nfse.asmx'
                    : 'https://www.issnetonline.com.br/homologaabrasf/webservicenfse204/nfse.asmx';

                return sendSoap($finalXml, $endpoint, $certs, $variation, 'consultar_url', true);
            };

            // Attempt 1: Default (Prioritize Note Number)
            $resultSoap = $performConsultarUrl(false);
            $respXml = $resultSoap['response_body'] ?? '';

            // Retry Logic: If Not Found (E212) and we tried Note Number, try RPS
            // Only retry if we actually have an RPS number
            if ((strpos($respXml, 'E212') !== false || strpos($respXml, 'não encontrada') !== false) && !empty($emissao['numero_rps'])) {
                $resultSoap = $performConsultarUrl(true); // Force RPS
                $respXml = $resultSoap['response_body'] ?? '';
            }

            // Parse Final Response
            if (strpos($respXml, '<Fault>') !== false) {
                $response['success'] = false;
                $response['message'] = 'Erro na API Prefeitura (Fault).';
                $response['debug_xml'] = $respXml;
            } elseif (strpos($respXml, 'ConsultarUrlNfseResposta') !== false) {
                $dom = new DOMDocument;
                $dom->preserveWhiteSpace = false;
                $dom->formatOutput = true;
                @$dom->loadXML($respXml);
                $formattedXml = $dom->saveXML();

                $url = '';
                if (preg_match('/<UrlVisualizacaoNfse>(.*?)<\/UrlVisualizacaoNfse>/', $respXml, $m)) {
                    $url = $m[1];
                } elseif (preg_match('/<Url>(.*?)<\/Url>/', $respXml, $m)) {
                    $url = $m[1];
                } elseif (preg_match('/<UrlNfse>(.*?)<\/UrlNfse>/', $respXml, $m)) {
                    $url = $m[1];
                }

                if ($url) {
                    $url = htmlspecialchars_decode($url); // Decode entities
                    $url_esc = mysqli_real_escape_string($link, $url);
                    DBExecute($link, "UPDATE NfseEmissoes SET url_pdf = '$url_esc' WHERE id_emissao = '$id_emissao'");
                    $response['success'] = true;
                    $response['message'] = "URL encontrada: $url";
                } else {
                    $response['success'] = false;
                    $response['message'] = 'Retorno recebido, mas URL não identificada.';
                    $response['debug_xml'] = $formattedXml;
                }
            } else {
                $response['success'] = false;
                $response['message'] = 'Erro no Retorno da Consulta.';
                $response['debug_xml'] = $respXml;
            }
            break;

        case 'consultar_e_vincular_nfse':
            $id_fatura = $_POST['id_fatura'] ?? '';
            $modelo_provedor = $_POST['modelo_provedor'] ?? 'nacional';
            $chave_acesso = trim($_POST['chave_acesso'] ?? '');
            $numero_dps = (int)($_POST['numero_dps'] ?? 0);
            $serie_dps = trim($_POST['serie_dps'] ?? '15');
            $tipo_busca = $_POST['tipo_busca'] ?? 'numero_nota';
            $numero_busca = trim($_POST['numero_busca'] ?? '');
            $serie_rps = trim($_POST['serie_rps'] ?? '');

            if (empty($id_fatura)) {
                $response['success'] = false;
                $response['message'] = "ID da Fatura é obrigatório.";
                break;
            }

            $id_fatura_esc = mysqli_real_escape_string($link, $id_fatura);
            $resFat = DBExecute($link, "SELECT * FROM Faturas WHERE id_fatura = '$id_fatura_esc'");
            $fatura = mysqli_fetch_assoc($resFat);
            if (!$fatura) {
                $response['success'] = false;
                $response['message'] = "Fatura não encontrada.";
                break;
            }

            $resConf = DBExecute($link, "SELECT * FROM ConfiguracoesEmissor LIMIT 1");
            $config = mysqli_fetch_assoc($resConf);
            if (!$config) {
                $response['success'] = false;
                $response['message'] = "Configurações do emissor não encontradas.";
                break;
            }

            // CONSULTA PADRÃO NACIONAL (SÉRIE / DPS)
            if ($modelo_provedor === 'nacional' || !empty($chave_acesso) || ($numero_dps > 0 && empty($numero_busca))) {
                if (empty($chave_acesso) && !$numero_dps) {
                    $response['success'] = false;
                    $response['message'] = "Informe o Número da DPS ou a Chave de Acesso (50 dígitos) para consulta no Padrão Nacional.";
                    break;
                }

                try {
                    $nfseService = new \Dinovatech\Modules\Fiscal\Services\NfseService($link);
                    $provider = $nfseService->getActiveProvider();
                    if (!empty($chave_acesso) && method_exists($provider, 'consultarPorChave')) {
                        $queryRes = $provider->consultarPorChave($chave_acesso);
                        if (!empty($queryRes->numeroDps)) {
                            $numero_dps = $queryRes->numeroDps;
                            $serie_dps = $queryRes->serieDps ?: $serie_dps;
                        }
                    } else {
                        $queryRes = $provider->consultarPorDocumento($serie_dps, $numero_dps);
                    }

                    if ($queryRes->encontrada && !empty($queryRes->numeroNota)) {
                        $numNotaEsc = mysqli_real_escape_string($link, $queryRes->numeroNota);
                        $numDpsEsc = mysqli_real_escape_string($link, $numero_dps);
                        $serieDpsEsc = mysqli_real_escape_string($link, $serie_dps);
                        $chaveEsc = mysqli_real_escape_string($link, $queryRes->chaveNfse ?: '');
                        $rawChave = $queryRes->chaveNfse ?: '';
                        $cleanChave = preg_replace('/^NFS/i', '', trim($rawChave));
                        $urlNacional = (!empty($cleanChave) && strlen($cleanChave) >= 40)
                            ? "https://www.nfse.gov.br/EmissorNacional/Notas/Visualizar/Index/{$cleanChave}"
                            : "https://nfse.fazenda.df.gov.br/NfseTax/";
                        $urlPdfEsc = mysqli_real_escape_string($link, $urlNacional);

                        // Checa colunas extras do Padrão Nacional
                        $chkProvCol = DBExecute($link, "SHOW COLUMNS FROM NfseEmissoes LIKE 'provider'");
                        $hasExtraCols = ($chkProvCol && mysqli_num_rows($chkProvCol) > 0);
                        $xmlRetornoEsc = mysqli_real_escape_string($link, $queryRes->xmlNfse ?: '');
                        $activeProvName = mysqli_real_escape_string($link, $provider->getProviderName());
                        $idDps = \Dinovatech\Modules\Fiscal\Formatters\DpsIdGenerator::generateDpsId(
                            $config['codigo_municipio'] ?: '5300108',
                            $config['cnpj'] ?? '',
                            $serie_dps,
                            $numero_dps
                        );
                        $idDpsEsc = mysqli_real_escape_string($link, $idDps);
                        @mysqli_query($link, "ALTER TABLE NfseEmissoes MODIFY COLUMN provider VARCHAR(50) NOT NULL DEFAULT 'legacy'");
                        @mysqli_query($link, "ALTER TABLE NfseEmissoes MODIFY COLUMN codigo_verificacao VARCHAR(100) NULL");
                        @mysqli_query($link, "ALTER TABLE NfseEmissoes MODIFY COLUMN numero_nota VARCHAR(50) NULL");
                        $calcData = AppHelper::calculateNfseData($link, $id_fatura);
                        $valServ = $calcData['success'] ? number_format((float)$calcData['total_servicos'], 2, '.', '') : '0.00';
                        $aliqIss = $calcData['success'] ? number_format((float)($calcData['tax_settings']['aliquota_iss'] ?: '0.00'), 2, '.', '') : '0.00';
                        $issRet = ($calcData['success'] && !empty($calcData['tax_settings']['iss_retido'])) ? '1' : '0';
                        $itemLista = mysqli_real_escape_string($link, $calcData['tax_settings']['item_lista_servico'] ?? '01.07');
                        $discrim = mysqli_real_escape_string($link, $calcData['discriminacao'] ?? 'Serviços Prestados');
                        $extraUpdate = $hasExtraCols ? ", provider = '$activeProvName', id_dps = '$idDpsEsc', chave_nfse = '$chaveEsc', url_visualizacao_nacional = '$urlPdfEsc'" : "";

                        $resExist = DBExecute($link, "SELECT id_emissao FROM NfseEmissoes WHERE id_fatura = '$id_fatura_esc' ORDER BY id_emissao DESC LIMIT 1");
                        if ($resExist && mysqli_num_rows($resExist) > 0) {
                            $rowEx = mysqli_fetch_assoc($resExist);
                            $idEm = $rowEx['id_emissao'];
                            $qSave = "UPDATE NfseEmissoes SET
                                numero_rps = '$numDpsEsc', serie_rps = '$serieDpsEsc', numero_nota = '$numNotaEsc',
                                codigo_verificacao = '$chaveEsc', ambiente = 'producao',
                                url_pdf = '$urlPdfEsc', xml_retorno = '$xmlRetornoEsc',
                                status = 'concluido', data_emissao = NOW()
                                {$extraUpdate}
                                WHERE id_emissao = '$idEm'";
                        } else {
                            $extraCols = $hasExtraCols ? ", provider, id_dps, chave_nfse, url_visualizacao_nacional" : "";
                            $extraVals = $hasExtraCols ? ", '$activeProvName', '$idDpsEsc', '$chaveEsc', '$urlPdfEsc'" : "";
                            $qSave = "INSERT INTO NfseEmissoes (
                                id_fatura, numero_rps, serie_rps, numero_nota, codigo_verificacao, ambiente,
                                valor_servico, aliquota_iss, iss_retido, item_lista_servico, discriminacao,
                                url_pdf, xml_retorno, status, data_emissao {$extraCols}
                            ) VALUES (
                                '$id_fatura_esc', '$numDpsEsc', '$serieDpsEsc', '$numNotaEsc', '$chaveEsc', 'producao',
                                '$valServ', '$aliqIss', '$issRet', '$itemLista', '$discrim',
                                '$urlPdfEsc', '$xmlRetornoEsc', 'concluido', NOW() {$extraVals}
                            )";
                        }
                        DBExecute($link, $qSave);
                        DBExecute($link, "UPDATE Faturas SET possui_nfse = 1, data_emissao_nfse = NOW() WHERE id_fatura = '$id_fatura_esc'");

                        $response['success'] = true;
                        $response['message'] = "NFS-e Nacional nº {$queryRes->numeroNota} localizada e vinculada com SUCESSO à Fatura #{$id_fatura}!";
                        break;
                    } else {
                        $response['success'] = false;
                        $response['message'] = $queryRes->message ?: "Nenhuma NFS-e localizada na SEFAZ-DF para a DPS nº {$numero_dps} (Série {$serie_dps}).";
                        break;
                    }
                } catch (\Throwable $exDps) {
                    $response['success'] = false;
                    $response['message'] = "Exceção ao consultar DPS no Padrão Nacional: " . $exDps->getMessage();
                    break;
                }
            }

            // CONSULTA MODELO LEGADO (ABRASF 2.04)
            require_once '../nfse_test/api.php';

            $hasCert = !empty($config['certificado_pfx_base64']) || !empty($config['caminho_certificado']);
            if (!$hasCert) {
                $response['success'] = false;
                $response['message'] = "Certificado digital não configurado.";
                break;
            }

            if (!empty($config['senha_certificado'])) {
                try {
                    $decrypted = EncryptionHelper::decrypt($config['senha_certificado']);
                    if ($decrypted) {
                        $config['senha_certificado'] = $decrypted;
                    }
                } catch (Exception $e) {
                }
            }

            $pfxContent = null;
            if (!empty($config['certificado_pfx_base64'])) {
                $pfxContent = base64_decode($config['certificado_pfx_base64']);
            } elseif (!empty($config['caminho_certificado'])) {
                $pfxPath = $config['caminho_certificado'];
                $finalPfxPath = null;
                if (file_exists($pfxPath)) {
                    $finalPfxPath = $pfxPath;
                } elseif (file_exists(__DIR__ . '/' . $pfxPath)) {
                    $finalPfxPath = __DIR__ . '/' . $pfxPath;
                } elseif (file_exists(__DIR__ . '/../' . $pfxPath)) {
                    $finalPfxPath = __DIR__ . '/../' . $pfxPath;
                }
                if ($finalPfxPath) {
                    $pfxContent = file_get_contents($finalPfxPath);
                }
            }

            if (!$pfxContent) {
                $response['success'] = false;
                $response['message'] = "Arquivo do Certificado PFX não encontrado.";
                break;
            }

            $certs = [];
            if (!openssl_pkcs12_read($pfxContent, $certs, $config['senha_certificado'])) {
                $response['success'] = false;
                $response['message'] = "Senha do certificado incorreta ou PFX inválido.";
                break;
            }

            $ambiente = $config['ambiente_emissao'] ?? 'producao';
            $endpoint = ($ambiente == 'producao')
                ? 'https://df.issnetonline.com.br/webservicenfse204/nfse.asmx'
                : 'https://www.issnetonline.com.br/homologaabrasf/webservicenfse204/nfse.asmx';

            if ($tipo_busca === 'numero_rps') {
                $serieFinal = $serie_rps ?: ($config['serie_rps'] ?? '3');
                $inputApi = [
                    'cnpj' => $config['cnpj'],
                    'im' => $config['inscricao_municipal'],
                    'numero_rps' => $numero_busca,
                    'serie_rps' => $serieFinal,
                    'tipo_rps' => '1'
                ];
                $xmlComponents = buildConsultarNfseRpsXml($inputApi);
                $methodSoap = 'consultar_rps';
            } else {
                $inputApi = [
                    'cnpj' => $config['cnpj'],
                    'im' => $config['inscricao_municipal'],
                    'numero' => $numero_busca
                ];
                $xmlComponents = buildConsultarXml($inputApi);
                $methodSoap = 'consultar';
            }

            $rootXml = $xmlComponents['root'];
            $rootId = $xmlComponents['id'];
            $uriRef = "";
            if (!empty($rootId)) {
                $rootXml = str_replace(' Id="' . $rootId . '"', '', $rootXml);
            }

            $signedXml = assinarRoot($rootXml, $certs, $uriRef, 'support_combo');
            $resultSoap = sendSoap($signedXml, $endpoint, $certs, 'support_combo', $methodSoap, true);
            $responseSoap = $resultSoap['response_body'] ?? '';

            // Check if response contains nota
            $hasNota = (strpos($responseSoap, '<Numero>') !== false && (strpos($responseSoap, '<CompNfse>') !== false || strpos($responseSoap, '<Nfse>') !== false || strpos($responseSoap, '<InfNfse>') !== false));

            if (!$hasNota) {
                $errorMsg = "Nota Fiscal não encontrada na consulta.";
                if (preg_match_all('/<Mensagem>(.*?)<\/Mensagem>/', $responseSoap, $matches)) {
                    $errorMsg = implode("\n", $matches[1]);
                } elseif (preg_match('/<Fault>(.*?)<\/Fault>/s', $responseSoap, $matches)) {
                    $errorMsg = strip_tags($matches[1]);
                }
                $response['success'] = false;
                $response['message'] = $errorMsg;
                $response['debug_xml'] = $responseSoap;
                break;
            }

            // Extract fields from XML
            $numeroNota = '';
            if (preg_match('/<Numero>(.*?)<\/Numero>/', $responseSoap, $m)) {
                $numeroNota = trim($m[1]);
            }
            $codigoVerificacao = '';
            if (preg_match('/<CodigoVerificacao>(.*?)<\/CodigoVerificacao>/', $responseSoap, $m)) {
                $codigoVerificacao = trim($m[1]);
            }
            $numeroRps = '';
            if (preg_match('/<IdentificacaoRps>.*?<Numero>(.*?)<\/Numero>/s', $responseSoap, $m)) {
                $numeroRps = trim($m[1]);
            } elseif ($tipo_busca === 'numero_rps') {
                $numeroRps = $numero_busca;
            }
            $serieRpsRes = '';
            if (preg_match('/<IdentificacaoRps>.*?<Serie>(.*?)<\/Serie>/s', $responseSoap, $m)) {
                $serieRpsRes = trim($m[1]);
            } else {
                $serieRpsRes = $serie_rps ?: ($config['serie_rps'] ?? '3');
            }
            $valorServico = '0.00';
            if (preg_match('/<ValorServicos>(.*?)<\/ValorServicos>/', $responseSoap, $m)) {
                $valorServico = trim($m[1]);
            }
            $aliquota = '0.00';
            if (preg_match('/<Aliquota>(.*?)<\/Aliquota>/', $responseSoap, $m)) {
                $aliquota = trim($m[1]);
            }
            $issRetido = 0;
            if (preg_match('/<IssRetido>(.*?)<\/IssRetido>/', $responseSoap, $m)) {
                $issRetido = ($m[1] == '1' ? 1 : 0);
            }
            $itemLista = '';
            if (preg_match('/<ItemListaServico>(.*?)<\/ItemListaServico>/', $responseSoap, $m)) {
                $itemLista = trim($m[1]);
            }
            $discriminacao = '';
            if (preg_match('/<Discriminacao>(.*?)<\/Discriminacao>/', $responseSoap, $m)) {
                $discriminacao = trim($m[1]);
            }
            $dataEmissaoNfse = date('Y-m-d H:i:s');
            if (preg_match('/<DataEmissao>(.*?)<\/DataEmissao>/', $responseSoap, $m)) {
                $dataEmissaoNfse = date('Y-m-d H:i:s', strtotime(trim($m[1])));
            }

            // Consultar URL PDF
            $urlPdf = '';
            try {
                $inputUrl = [
                    'cnpj' => $config['cnpj'],
                    'im' => $config['inscricao_municipal'],
                    'numero_nota' => $numeroNota ?: '0',
                    'numero_rps' => $numeroRps ?: '0',
                    'serie_rps' => $serieRpsRes,
                    'tipo_rps' => '1'
                ];
                $xmlUrl = buildConsultarUrlNfseXml($inputUrl);
                $rootUrlXml = $xmlUrl['root'];
                if (!empty($xmlUrl['id'])) {
                    $rootUrlXml = str_replace(' Id="' . $xmlUrl['id'] . '"', '', $rootUrlXml);
                }
                $signedUrlXml = assinarRoot($rootUrlXml, $certs, "", 'support_combo');
                $resUrlSoap = sendSoap($signedUrlXml, $endpoint, $certs, 'support_combo', 'consultar_url', true);
                $bodyUrl = $resUrlSoap['response_body'] ?? '';
                if (preg_match('/<UrlVisualizacaoNfse>(.*?)<\/UrlVisualizacaoNfse>/', $bodyUrl, $mU) ||
                    preg_match('/<Url>(.*?)<\/Url>/', $bodyUrl, $mU) ||
                    preg_match('/<UrlNfse>(.*?)<\/UrlNfse>/', $bodyUrl, $mU)) {
                    $urlPdf = htmlspecialchars_decode(trim($mU[1]));
                }
            } catch (Exception $e) {
                // PDF URL fetch optional
            }

            // Salvar no Banco
            $numNota_esc = mysqli_real_escape_string($link, $numeroNota);
            $codVerif_esc = mysqli_real_escape_string($link, $codigoVerificacao);
            $numRps_esc = !empty($numeroRps) ? (int)$numeroRps : 'NULL';
            $serieRps_esc = mysqli_real_escape_string($link, $serieRpsRes);
            $valServ_esc = number_format((float)$valorServico, 2, '.', '');
            $aliq_esc = number_format((float)$aliquota, 2, '.', '');
            $itemLista_esc = mysqli_real_escape_string($link, $itemLista);
            $disc_esc = mysqli_real_escape_string($link, $discriminacao);
            $urlPdf_esc = mysqli_real_escape_string($link, $urlPdf);
            $xmlRet_esc = mysqli_real_escape_string($link, $responseSoap);

            $queryIns = "INSERT INTO NfseEmissoes (
                id_fatura, numero_rps, serie_rps, numero_nota, codigo_verificacao, ambiente,
                valor_servico, aliquota_iss, iss_retido, item_lista_servico, discriminacao,
                url_pdf, xml_retorno, status, data_emissao
            ) VALUES (
                '$id_fatura_esc', $numRps_esc, '$serieRps_esc', '$numNota_esc', '$codVerif_esc', '$ambiente',
                '$valServ_esc', '$aliq_esc', '$issRetido', '$itemLista_esc', '$disc_esc',
                '$urlPdf_esc', '$xmlRet_esc', 'concluido', '$dataEmissaoNfse'
            )";
            $resIns = DBExecute($link, $queryIns);

            if (!$resIns) {
                $response['success'] = false;
                $response['message'] = "Erro ao registrar emissão no banco: " . mysqli_error($link);
                break;
            }

            // Atualiza Fatura
            @DBExecute($link, "UPDATE Faturas SET possui_nfse = 1, data_emissao_nfse = '$dataEmissaoNfse' WHERE id_fatura = '$id_fatura_esc'");

            // Sincroniza sequencial de RPS se aplicável
            if (!empty($numeroRps)) {
                if ($ambiente == 'producao' && (int)$numeroRps > (int)($config['ultimo_rps_producao'] ?? 0)) {
                    DBExecute($link, "UPDATE ConfiguracoesEmissor SET ultimo_rps_producao = " . (int)$numeroRps . " WHERE id_config = {$config['id_config']}");
                } elseif ($ambiente != 'producao' && (int)$numeroRps > (int)($config['ultimo_rps_homologacao'] ?? 0)) {
                    DBExecute($link, "UPDATE ConfiguracoesEmissor SET ultimo_rps_homologacao = " . (int)$numeroRps . " WHERE id_config = {$config['id_config']}");
                }
            }

            $response['success'] = true;
            $response['message'] = "NFS-e Nº $numeroNota vinculada com sucesso à Fatura #$id_fatura!";
            $response['data'] = [
                'numero_nota' => $numeroNota,
                'codigo_verificacao' => $codigoVerificacao,
                'numero_rps' => $numeroRps,
                'url_pdf' => $urlPdf
            ];
            break;

        case 'importar_nfse_xml':
            $id_fatura = $_POST['id_fatura'] ?? '';
            if (empty($id_fatura)) {
                $response['success'] = false;
                $response['message'] = "ID da Fatura é obrigatório.";
                break;
            }

            $xmlContent = '';
            if (isset($_FILES['xml_file']) && $_FILES['xml_file']['error'] === UPLOAD_ERR_OK) {
                $xmlContent = file_get_contents($_FILES['xml_file']['tmp_name']);
            } elseif (!empty($_POST['xml_content'])) {
                $xmlContent = trim($_POST['xml_content']);
            }

            if (empty($xmlContent)) {
                $response['success'] = false;
                $response['message'] = "Selecione um arquivo .xml ou cole o conteúdo do XML da NFS-e.";
                break;
            }

            try {
                $nfseService = new \Dinovatech\Modules\Fiscal\Services\NfseService($link);
                $userId = $_SESSION['usuario_id'] ?? null;
                $importRes = $nfseService->importarXmlNfse((int)$id_fatura, $xmlContent, $userId);

                $response['success'] = $importRes['success'];
                $response['message'] = $importRes['message'];
                if (!empty($importRes['numero_nota'])) {
                    $response['numero_nota'] = $importRes['numero_nota'];
                }
                if (!empty($importRes['chave_nfse'])) {
                    $response['chave_nfse'] = $importRes['chave_nfse'];
                }
            } catch (\Throwable $e) {
                $response['success'] = false;
                $response['message'] = "Erro ao processar e vincular o XML da NFS-e: " . $e->getMessage();
            }
            break;

        case 'vincular_nfse_manual':
            $id_fatura = $_POST['id_fatura'] ?? '';
            $numero_nota = trim($_POST['numero_nota'] ?? '');
            $codigo_verificacao = trim($_POST['codigo_verificacao'] ?? '');
            $chave_nfse = trim($_POST['chave_nfse'] ?? ($_POST['chave_acesso'] ?? ''));
            $numero_rps = trim($_POST['numero_rps'] ?? '');
            $serie_rps = trim($_POST['serie_rps'] ?? '');
            $url_pdf = trim($_POST['url_pdf'] ?? '');
            $data_emissao = trim($_POST['data_emissao'] ?? '');

            if (empty($id_fatura) || empty($numero_nota)) {
                $response['success'] = false;
                $response['message'] = "ID da Fatura e Número da NFS-e são obrigatórios.";
                break;
            }

            $id_fatura_esc = mysqli_real_escape_string($link, $id_fatura);
            $resFat = DBExecute($link, "SELECT * FROM Faturas WHERE id_fatura = '$id_fatura_esc'");
            $fatura = mysqli_fetch_assoc($resFat);
            if (!$fatura) {
                $response['success'] = false;
                $response['message'] = "Fatura não encontrada.";
                break;
            }

            $resConf = DBExecute($link, "SELECT * FROM ConfiguracoesEmissor LIMIT 1");
            $config = mysqli_fetch_assoc($resConf);
            $ambiente = $config['ambiente_emissao'] ?? 'producao';
            $serieFinal = $serie_rps ?: ($config['serie_rps'] ?? '3');

            $dataEmissaoFinal = !empty($data_emissao) ? date('Y-m-d H:i:s', strtotime($data_emissao)) : date('Y-m-d H:i:s');

            $numNota_esc = mysqli_real_escape_string($link, $numero_nota);
            $codVerif_esc = mysqli_real_escape_string($link, $codigo_verificacao);
            $numRps_esc = !empty($numero_rps) ? (int)$numero_rps : 'NULL';
            $serieRps_esc = mysqli_real_escape_string($link, $serieFinal);
            $urlPdf_esc = mysqli_real_escape_string($link, $url_pdf);
            $valServ_esc = number_format((float)($fatura['valor_total'] ?? 0), 2, '.', '');

            if (empty($chave_nfse) && preg_match('/^[0-9A-Z]{40,50}$/i', $codigo_verificacao)) {
                $chave_nfse = $codigo_verificacao;
            }

            $isNacional = !empty($chave_nfse) || in_array($config['nfse_provider'] ?? '', ['nacional', 'sefin_nacional']);
            $providerVal = $isNacional ? ($config['nfse_provider'] ?? 'sefin_nacional') : 'legacy';

            if (!empty($chave_nfse) && empty($url_pdf)) {
                $cleanChave = preg_replace('/^NFS/i', '', trim($chave_nfse));
                $url_pdf = "https://www.nfse.gov.br/EmissorNacional/Notas/Visualizar/Index/{$cleanChave}";
                $urlPdf_esc = mysqli_real_escape_string($link, $url_pdf);
            }

            @mysqli_query($link, "ALTER TABLE NfseEmissoes MODIFY COLUMN provider VARCHAR(50) NOT NULL DEFAULT 'legacy'");
            @mysqli_query($link, "ALTER TABLE NfseEmissoes MODIFY COLUMN codigo_verificacao VARCHAR(100) NULL");
            @mysqli_query($link, "ALTER TABLE NfseEmissoes MODIFY COLUMN numero_nota VARCHAR(50) NULL");

            $chkProvCol = DBExecute($link, "SHOW COLUMNS FROM NfseEmissoes LIKE 'provider'");
            $hasExtraCols = ($chkProvCol && mysqli_num_rows($chkProvCol) > 0);
            $idDpsVal = (!empty($numero_rps) && $isNacional)
                ? \Dinovatech\Modules\Fiscal\Formatters\DpsIdGenerator::generateDpsId($config['codigo_municipio'] ?: '5300108', $config['cnpj'] ?? '', $serieFinal, (int)$numero_rps)
                : '';
            $idDpsEsc = mysqli_real_escape_string($link, $idDpsVal);
            $chaveEsc = mysqli_real_escape_string($link, $chave_nfse);
            $extraCols = $hasExtraCols ? ", provider, id_dps, chave_nfse, url_visualizacao_nacional" : "";
            $extraVals = $hasExtraCols ? ", '$providerVal', '$idDpsEsc', '$chaveEsc', '$urlPdf_esc'" : "";

            $queryIns = "INSERT INTO NfseEmissoes (
                id_fatura, numero_rps, serie_rps, numero_nota, codigo_verificacao, ambiente,
                valor_servico, aliquota_iss, iss_retido, url_pdf, status, data_emissao {$extraCols}
            ) VALUES (
                '$id_fatura_esc', $numRps_esc, '$serieRps_esc', '$numNota_esc', '$codVerif_esc', '$ambiente',
                '$valServ_esc', '0.00', 0, '$urlPdf_esc', 'concluido', '$dataEmissaoFinal' {$extraVals}
            )";
            $resIns = DBExecute($link, $queryIns);

            if (!$resIns) {
                $response['success'] = false;
                $response['message'] = "Erro ao registrar emissão manual: " . mysqli_error($link);
                break;
            }

            @DBExecute($link, "UPDATE Faturas SET possui_nfse = 1, data_emissao_nfse = '$dataEmissaoFinal' WHERE id_fatura = '$id_fatura_esc'");

            if (!empty($numero_rps)) {
                if ($ambiente == 'producao' && (int)$numero_rps > (int)($config['ultimo_rps_producao'] ?? 0)) {
                    DBExecute($link, "UPDATE ConfiguracoesEmissor SET ultimo_rps_producao = " . (int)$numero_rps . " WHERE id_config = {$config['id_config']}");
                } elseif ($ambiente != 'producao' && (int)$numero_rps > (int)($config['ultimo_rps_homologacao'] ?? 0)) {
                    DBExecute($link, "UPDATE ConfiguracoesEmissor SET ultimo_rps_homologacao = " . (int)$numero_rps . " WHERE id_config = {$config['id_config']}");
                }
            }

            $response['success'] = true;
            $response['message'] = "NFS-e Nº $numero_nota vinculada manualmente com sucesso!";
            break;

        // --- MÓDULO VET: ARQUIVOS E RECEITAS ---

        case 'upload_arquivo_atendimento':
            $id_atendimento = $_POST['id_atendimento'] ?? '';

            if (empty($id_atendimento) || !isset($_FILES['arquivo']) || $_FILES['arquivo']['error'] !== UPLOAD_ERR_OK) {
                $response['message'] = "Atendimento ou arquivo inválido.";
                break;
            }

            $maxSize = 10 * 1024 * 1024;
            if ($_FILES['arquivo']['size'] > $maxSize) {
                $response['message'] = "Arquivo excede 10MB.";
                break;
            }

            $nomeOriginal = $_FILES['arquivo']['name'];
            $extensao = pathinfo($nomeOriginal, PATHINFO_EXTENSION);
            $nomeArquivoBucket = 'arquivos_vet/' . time() . '_' . $id_atendimento . '_' . substr(md5(uniqid()), 0, 8) . '.' . $extensao;

            $pathConfig = __DIR__ . '/../oci-s3.php';
            if (file_exists($pathConfig)) {
                include $pathConfig;
            } else {
                $response['message'] = "Erro na conf de storage.";
                break;
            }

            if (!isset($urlBucketPreauth)) {
                $response['message'] = "URL Bucket não definida.";
                break;
            }

            $urlUpload = $urlBucketPreauth . $nomeArquivoBucket;
            $caminhoTemp = $_FILES['arquivo']['tmp_name'];
            $tamanhoBytes = $_FILES['arquivo']['size'];
            $mimeType = mime_content_type($caminhoTemp);
            $conteudoArquivo = file_get_contents($caminhoTemp);

            $ch = curl_init($urlUpload);
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT');
            curl_setopt($ch, CURLOPT_POSTFIELDS, $conteudoArquivo);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Content-Type: ' . $mimeType,
                'Content-Length: ' . strlen($conteudoArquivo)
            ]);

            $resultCurl = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($httpCode >= 200 && $httpCode < 300) {
                $link = DBConnect();
                if (!$link)
                    $link = DBConnect();

                $nomeOriginalSafe = mysqli_real_escape_string($link, $nomeOriginal);
                $urlPublicaSafe = mysqli_real_escape_string($link, $urlUpload);
                $mimeTypeSafe = mysqli_real_escape_string($link, $mimeType);
                $descricao = $_POST['descricao'] ?? '';
                $descricaoSafe = mysqli_real_escape_string($link, $descricao);

                $queryArquivo = "INSERT INTO Arquivos (nome_original, url_publica, tamanho_bytes, tipo_mime, descricao) 
                                 VALUES ('$nomeOriginalSafe', '$urlPublicaSafe', '$tamanhoBytes', '$mimeTypeSafe', '$descricaoSafe')";

                if (DBExecute($link, $queryArquivo)) {
                    $idArquivo = mysqli_insert_id($link);
                    $idAtendimentoSafe = mysqli_real_escape_string($link, $id_atendimento);
                    $queryVinculo = "INSERT INTO AtendimentoArquivos (id_atendimento, id_arquivo) VALUES ('$idAtendimentoSafe', '$idArquivo')";

                    if (DBExecute($link, $queryVinculo)) {
                        $response['success'] = true;
                        $response['message'] = "Arquivo anexado ao atendimento!";
                        // Retornar dados para atualizar a lista via JS
                        $response['arquivo'] = [
                            'id_arquivo' => $idArquivo,
                            'nome_original' => $nomeOriginal,
                            'url_publica' => $urlUpload,
                            'tamanho_bytes' => $tamanhoBytes
                        ];
                    } else {
                        $response['message'] = "Erro ao vincular no atendimento: " . mysqli_error($link);
                    }
                } else {
                    $response['message'] = "Erro db arquivo: " . mysqli_error($link);
                }
            } else {
                $response['message'] = "Upload Cloud falhou. HTTP $httpCode";
            }
            break;

        case 'get_atendimento_arquivos':
            $id_atendimento = $_POST['id_atendimento'] ?? '';
            if (empty($id_atendimento)) {
                $response['message'] = "ID Atendimento invalido";
            } else {
                $id_atendimento = mysqli_real_escape_string($link, $id_atendimento);
                $query = "SELECT A.id_arquivo, A.nome_original, A.url_publica, A.tamanho_bytes, A.data_upload, A.descricao 
                          FROM Arquivos A
                          JOIN AtendimentoArquivos AA ON A.id_arquivo = AA.id_arquivo
                          WHERE AA.id_atendimento = '$id_atendimento'
                          ORDER BY A.data_upload DESC";
                $result = DBExecute($link, $query);
                $arquivos = [];
                if ($result) {
                    while ($row = mysqli_fetch_assoc($result)) {
                        $arquivos[] = $row;
                    }
                    $response['success'] = true;
                    $response['data'] = $arquivos;
                }
            }
            break;

        case 'excluir_arquivo_atendimento':
            $id_arquivo = $_POST['id_arquivo'] ?? '';
            if (empty($id_arquivo)) {
                $response['message'] = "ID necessário";
            } else {
                $id_arquivo = mysqli_real_escape_string($link, $id_arquivo);
                // Remove de Arquivos. A FK Cascade limpa AtendimentoArquivos.
                $query = "DELETE FROM Arquivos WHERE id_arquivo = '$id_arquivo'";
                if (DBExecute($link, $query)) {
                    $response['success'] = true;
                    $response['message'] = "Arquivo removido.";
                } else {
                    $response['message'] = "Erro ao excluir: " . mysqli_error($link);
                }
            }
            break;

        case 'salvar_receita':
            $id_atendimento = $_POST['id_atendimento'] ?? '';
            $id_receita = $_POST['id_receita'] ?? ''; // New param for Edit
            $itens = json_decode($_POST['itens'] ?? '[]', true);
            $observacoes = $_POST['observacoes'] ?? '';

            if (empty($id_atendimento)) {
                $response['message'] = "Atendimento obrigatório.";
                break;
            }
            if (empty($itens) || !is_array($itens)) {
                $response['message'] = "Nenhum item na receita.";
                break;
            }

            $id_atendimento = mysqli_real_escape_string($link, $id_atendimento);
            $observacoes = mysqli_real_escape_string($link, $observacoes);

            if (!empty($id_receita)) {
                // UPDATE MODE
                $id_receita = mysqli_real_escape_string($link, $id_receita);
                $qUpdate = "UPDATE Receitas SET observacoes = '$observacoes' WHERE id_receita = '$id_receita' AND id_atendimento = '$id_atendimento'";
                if (!DBExecute($link, $qUpdate)) {
                    $response['message'] = "Erro ao atualizar receita: " . mysqli_error($link);
                    break;
                }
                // Clear old items to replace with new ones
                DBExecute($link, "DELETE FROM ItensReceita WHERE id_receita = '$id_receita'");
                $idReceita = $id_receita; // Use existing ID
                $actionMsg = "atualizada";
            } else {
                // INSERT MODE
                $queryReceita = "INSERT INTO Receitas (id_atendimento, observacoes, data_receita) VALUES ('$id_atendimento', '$observacoes', NOW())";
                if (DBExecute($link, $queryReceita)) {
                    $idReceita = mysqli_insert_id($link);
                    $actionMsg = "criada";
                } else {
                    $response['message'] = "Erro ao criar receita: " . mysqli_error($link);
                    break;
                }
            }

            // Insert Items (Common for both)
            foreach ($itens as $item) {
                $nome = mysqli_real_escape_string($link, $item['nome_medicamento'] ?? '');
                $qtd = mysqli_real_escape_string($link, $item['quantidade'] ?? '');
                $uso = mysqli_real_escape_string($link, $item['uso'] ?? '');
                $cat = mysqli_real_escape_string($link, $item['categoria'] ?? 'Veterinaria');
                $pos = mysqli_real_escape_string($link, $item['posologia'] ?? '');

                $queryItem = "INSERT INTO ItensReceita (id_receita, nome_medicamento, quantidade, uso, categoria, posologia)
                              VALUES ('$idReceita', '$nome', '$qtd', '$uso', '$cat', '$pos')";
                DBExecute($link, $queryItem);
            }
            $response['success'] = true;
            $response['message'] = "Receita $actionMsg com sucesso!";
            break;

        case 'get_receitas_atendimento':
            $id_atendimento = $_POST['id_atendimento'] ?? '';
            if (empty($id_atendimento)) {
                $response['message'] = "ID necessário";
                break;
            }
            $id_atendimento = mysqli_real_escape_string($link, $id_atendimento);

            // Buscar receitas
            $qReceitas = "SELECT * FROM Receitas WHERE id_atendimento = '$id_atendimento' ORDER BY data_receita DESC";
            $resReceitas = DBExecute($link, $qReceitas);
            $receitas = [];
            while ($r = mysqli_fetch_assoc($resReceitas)) {
                $r['itens'] = [];
                // Buscar itens desta receita
                $idR = $r['id_receita'];
                $qItens = "SELECT * FROM ItensReceita WHERE id_receita = '$idR'";
                $resItens = DBExecute($link, $qItens);
                while ($i = mysqli_fetch_assoc($resItens)) {
                    $r['itens'][] = $i;
                }
                $receitas[] = $r;
            }
            $response['success'] = true;
            $response['data'] = $receitas;
            break;

        case 'excluir_receita':
            $id_receita = $_POST['id_receita'] ?? '';
            if (empty($id_receita)) {
                $response['message'] = "ID inválido";
                break;
            }
            $id_receita = mysqli_real_escape_string($link, $id_receita);
            $query = "DELETE FROM Receitas WHERE id_receita = '$id_receita'";
            if (DBExecute($link, $query)) {
                $response['success'] = true;
                $response['message'] = "Receita excluída.";
            } else {
                $response['message'] = "Erro ao excluir: " . mysqli_error($link);
            }
            break;

        case 'check_migrations_status':
            $migrationsDir = __DIR__ . '/../database/migrations/';
            if (!is_dir($migrationsDir)) {
                if (is_dir(__DIR__ . '/database/migrations/')) {
                    $migrationsDir = __DIR__ . '/database/migrations/';
                } else {
                    mkdir($migrationsDir, 0755, true);
                }
            }

            // Ensure table exists
            $link->query("CREATE TABLE IF NOT EXISTS migrations_history (
                id INT AUTO_INCREMENT PRIMARY KEY,
                migration_name VARCHAR(255) NOT NULL UNIQUE,
                executed_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )");

            $files = glob($migrationsDir . '*.sql');
            $executed = [];
            $res = $link->query("SELECT migration_name FROM migrations_history");
            while ($row = $res->fetch_assoc())
                $executed[] = $row['migration_name'];

            $pending = 0;
            if ($files) {
                foreach ($files as $file) {
                    if (!in_array(basename($file), $executed))
                        $pending++;
                }
            }

            $response['success'] = true;
            $response['pending_count'] = $pending;
            break;

        case 'run_migrations':
            $migrationsDir = __DIR__ . '/../database/migrations/';
            if (!is_dir($migrationsDir)) {
                if (is_dir(__DIR__ . '/database/migrations/')) {
                    $migrationsDir = __DIR__ . '/database/migrations/';
                } else {
                    mkdir($migrationsDir, 0755, true);
                }
            }

            // Ensure table exists
            $link->query("CREATE TABLE IF NOT EXISTS migrations_history (
                 id INT AUTO_INCREMENT PRIMARY KEY,
                 migration_name VARCHAR(255) NOT NULL UNIQUE,
                 executed_at DATETIME DEFAULT CURRENT_TIMESTAMP
             )");

            $files = glob($migrationsDir . '*.sql');
            if ($files) {
                sort($files);
            } else {
                $files = [];
            }

            $executed = [];
            $res = $link->query("SELECT migration_name FROM migrations_history");
            while ($row = $res->fetch_assoc())
                $executed[] = $row['migration_name'];

            $logs = [];
            $pendingCount = 0;
            $errorOccurred = false;

            foreach ($files as $file) {
                $filename = basename($file);
                if (in_array($filename, $executed))
                    continue;

                $pendingCount++;
                $logs[] = "Migrating: $filename...";

                $content = file_get_contents($file);
                if (empty(trim($content))) {
                    $logs[] = "SKIPPED (Empty file).";
                    continue;
                }

                if (mysqli_multi_query($link, $content)) {
                    do {
                        if ($result = mysqli_store_result($link))
                            mysqli_free_result($result);
                    } while (mysqli_more_results($link) && mysqli_next_result($link));

                    if (mysqli_errno($link)) {
                        $logs[] = "ERROR: " . mysqli_error($link);
                        $errorOccurred = true;
                        break;
                    }

                    $filenameEscaped = mysqli_real_escape_string($link, $filename);
                    $link->query("INSERT INTO migrations_history (migration_name) VALUES ('$filenameEscaped')");
                    $logs[] = "DONE.";
                } else {
                    $logs[] = "ERROR executing query: " . mysqli_error($link);
                    $errorOccurred = true;
                    break;
                }
            }

            if ($pendingCount == 0)
                $logs[] = "Nenhuma migração pendente.";
            else
                $logs[] = "Migrações finalizadas.";

            $response['success'] = !$errorOccurred;
            $response['logs'] = $logs;
            break;

        // --- MODELOS DE DOCUMENTOS ---

        case 'get_modelos_documentos':
            $query = "SELECT * FROM ModelosDocumentos WHERE ativo = 1 ORDER BY titulo ASC";
            $result = DBExecute($link, $query);
            $modelos = [];
            while ($row = mysqli_fetch_assoc($result)) {
                $modelos[] = $row;
            }
            $response['success'] = true;
            $response['data'] = $modelos;
            break;

        case 'get_modelo_detalhes':
            $id = $_POST['id'] ?? 0;
            $id = mysqli_real_escape_string($link, $id);
            $query = "SELECT * FROM ModelosDocumentos WHERE id_modelo = '$id'";
            $result = DBExecute($link, $query);
            if ($result && mysqli_num_rows($result) > 0) {
                $response['success'] = true;
                $response['data'] = mysqli_fetch_assoc($result);
            } else {
                $response['message'] = "Modelo não encontrado.";
            }
            break;

        case 'get_modelo_vars_preview':
            $id_modelo = $_POST['id_modelo'] ?? 0;
            $id_atendimento = $_POST['id_atendimento'] ?? 0;
            $id_recorrencia = $_POST['id_recorrencia'] ?? 0;

            if (!$id_modelo || (!$id_atendimento && !$id_recorrencia)) {
                $response['message'] = "ID do modelo e (atendimento ou recorrência) necessários.";
                break;
            }

            // 1. Fetch Model Content
            $qm = "SELECT conteudo FROM ModelosDocumentos WHERE id_modelo = '$id_modelo'";
            $rm = DBExecute($link, $qm);
            $modelo = mysqli_fetch_assoc($rm);
            $texto = $modelo['conteudo'];

            // 2. Fetch Data
            $dados = [];
            if ($id_atendimento) {
                $qa = "SELECT a.*, 
                        p.nome as nome_pet, p.especie, p.raca, p.sexo, p.peso as peso_pet, p.data_nascimento as nascimento,
                        c.nome as nome_tutor, c.cpf_cnpj as cpf_tutor, c.endereco as endereco_tutor, c.email as email_tutor, c.telefone as telefone_tutor,
                        v.nome as nome_vet, v.crmv as crmv_vet
                       FROM Atendimentos a
                       LEFT JOIN Pets p ON a.id_pet = p.id_pet
                       LEFT JOIN Clientes c ON p.id_cliente = c.id_cliente
                       LEFT JOIN Veterinarios v ON a.id_vet = v.id_vet
                       WHERE a.id_atendimento = '$id_atendimento'";
                $ra = DBExecute($link, $qa);
                $dados = mysqli_fetch_assoc($ra);
            } elseif ($id_recorrencia) {
                $q = "SELECT r.*, r.id_cliente as rec_id_cliente,
                        c.*, c.id_cliente as client_id_final, c.nome as nome_tutor, c.cpf_cnpj as cpf_tutor, c.endereco as endereco_tutor, c.email as email_tutor, c.telefone as telefone_tutor,
                        s.nome_servico
                        FROM Recorrencias r
                        LEFT JOIN Clientes c ON r.id_cliente = c.id_cliente
                        LEFT JOIN Servicos s ON r.id_servico = s.id_servico
                        WHERE r.id_recorrencia = '$id_recorrencia'";
                $r = DBExecute($link, $q);
                $dados = mysqli_fetch_assoc($r);

                // Defaults
                $dados['nome_pet'] = 'N/A';
                $dados['especie'] = 'N/A';
                $dados['raca'] = 'N/A';
                $dados['sexo'] = 'N/A';
                $dados['nome_vet'] = 'N/A';
                $dados['crmv_vet'] = 'N/A';
                $dados['nascimento'] = null;
            }

            // 2b. Company
            $qc = "SELECT * FROM ConfiguracoesEmissor LIMIT 1";
            $rc = DBExecute($link, $qc);
            $empresa = mysqli_fetch_assoc($rc);

            // Calculate Age
            $idade = 'N/I';
            $data_nascimento = '';
            if (!empty($dados['nascimento'])) {
                $nasc = new DateTime($dados['nascimento']);
                $hoje = new DateTime();
                $diff = $hoje->diff($nasc);
                $idade = $diff->y . ' anos';
                if ($diff->y < 1)
                    $idade = $diff->m . ' meses';
                $data_nascimento = date('d/m/Y', strtotime($dados['nascimento']));
            }

            // Calculate City
            $nomeCidade = 'São Paulo';
            if (!empty($empresa['codigo_municipio'])) {
                // Try helper
                $ibgeCidade = AppHelper::getCidadePorCodigo($empresa['codigo_municipio']);
                if ($ibgeCidade)
                    $nomeCidade = $ibgeCidade;
            }

            // Helper for CPF
            if (!function_exists('formatCpfCnpj_Preview')) {
                function formatCpfCnpj_Preview($pCpfCnpj)
                {
                    $cnpj_cpf = preg_replace("/\D/", '', $pCpfCnpj);
                    if (strlen($cnpj_cpf) === 11)
                        return preg_replace("/(\d{3})(\d{3})(\d{3})(\d{2})/", "\$1.\$2.\$3-\$4", $cnpj_cpf);
                    if (strlen($cnpj_cpf) === 14)
                        return preg_replace("/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/", "\$1.\$2.\$3/\$4-\$5", $cnpj_cpf);
                    return $pCpfCnpj;
                }
            }

            // Endereço Completo do Cliente
            $enderecoCompleto = trim($dados['endereco_tutor'] ?? $dados['endereco'] ?? '');
            if (!empty($dados['numero'])) {
                $enderecoCompleto .= ', ' . $dados['numero'];
            }
            if (!empty($dados['complemento'])) {
                $enderecoCompleto .= ' - ' . $dados['complemento'];
            }
            if (!empty($dados['bairro'])) {
                $enderecoCompleto .= ', Bairro ' . $dados['bairro'];
            }
            if (!empty($dados['uf'])) {
                $enderecoCompleto .= ' - ' . $dados['uf'];
            }
            if (!empty($dados['cep'])) {
                $enderecoCompleto .= ', CEP: ' . $dados['cep'];
            }

            // Dia do Vencimento
            $diaVencimento = '';
            if (!empty($dados['dia_vencimento'])) {
                $diaVencimento = str_pad($dados['dia_vencimento'], 2, '0', STR_PAD_LEFT);
            } elseif (!empty($dados['data_inicio_cobranca'])) {
                $diaVencimento = date('d', strtotime($dados['data_inicio_cobranca']));
            }

            // Vigência em Meses
            $mesesVigencia = '12';
            if (!empty($dados['data_inicio_cobranca']) && !empty($dados['data_fim_cobranca'])) {
                try {
                    $d1 = new DateTime($dados['data_inicio_cobranca']);
                    $d2 = new DateTime($dados['data_fim_cobranca']);
                    $diffVig = $d1->diff($d2);
                    $totM = ($diffVig->y * 12) + $diffVig->m;
                    if ($totM > 0) $mesesVigencia = (string)$totM;
                } catch (Exception $eVig) {}
            }

            $nomeCliente = $dados['nome_tutor'] ?? $dados['nome'] ?? '';
            $cpfCnpjCliente = formatCpfCnpj_Preview($dados['cpf_tutor'] ?? $dados['cpf_cnpj'] ?? '');
            $ieCliente = $dados['inscricao_estadual'] ?? '';
            $imCliente = $dados['inscricao_municipal'] ?? '';
            $valorContratoFmt = isset($dados['valor_sugerido_recorrencia']) ? 'R$ ' . number_format($dados['valor_sugerido_recorrencia'], 2, ',', '.') : '';

            // Map ALL available variables
            $vars = [
                '{{NOME_TUTOR}}' => $nomeCliente,
                '{{NOME_CLIENTE}}' => $nomeCliente,
                '{{RAZAO_SOCIAL_CLIENTE}}' => $nomeCliente,
                '{{CPF_TUTOR}}' => $cpfCnpjCliente,
                '{{CPF_CNPJ_CLIENTE}}' => $cpfCnpjCliente,
                '{{CPF_CLIENTE}}' => $cpfCnpjCliente,
                '{{CNPJ_CLIENTE}}' => $cpfCnpjCliente,
                '{{IE_CLIENTE}}' => $ieCliente,
                '{{INSCRICAO_ESTADUAL_CLIENTE}}' => $ieCliente,
                '{{IM_CLIENTE}}' => $imCliente,
                '{{INSCRICAO_MUNICIPAL_CLIENTE}}' => $imCliente,
                '{{ENDERECO_TUTOR}}' => $enderecoCompleto,
                '{{ENDERECO_CLIENTE}}' => $enderecoCompleto,
                '{{LOGRADOURO_CLIENTE}}' => $dados['endereco_tutor'] ?? $dados['endereco'] ?? '',
                '{{NUMERO_CLIENTE}}' => $dados['numero'] ?? '',
                '{{BAIRRO_CLIENTE}}' => $dados['bairro'] ?? '',
                '{{COMPLEMENTO_CLIENTE}}' => $dados['complemento'] ?? '',
                '{{CEP_CLIENTE}}' => $dados['cep'] ?? '',
                '{{UF_CLIENTE}}' => $dados['uf'] ?? '',
                '{{EMAIL_CLIENTE}}' => $dados['email_tutor'] ?? $dados['email'] ?? '',
                '{{TELEFONE_CLIENTE}}' => $dados['telefone_tutor'] ?? $dados['telefone'] ?? '',
                '{{NOME_PET}}' => $dados['nome_pet'],
                '{{ESPECIE_PET}}' => $dados['especie'],
                '{{RACA_PET}}' => $dados['raca'],
                '{{NASCIMENTO_PET}}' => $data_nascimento,
                '{{IDADE_PET}}' => $idade,
                '{{PESO_PET}}' => $dados['peso'] ?? $dados['peso_pet'] ?? '',
                '{{SEXO_PET}}' => $dados['sexo'],
                '{{NOME_VET}}' => $dados['nome_vet'],
                '{{CRMV_VET}}' => $dados['crmv_vet'],
                '{{SERVICO_NOME}}' => $dados['nome_servico'] ?? '',
                '{{VALOR_CONTRATO}}' => $valorContratoFmt,
                '{{VALOR_RECORRENTE}}' => $valorContratoFmt,
                '{{DATA_INICIO}}' => !empty($dados['data_inicio_cobranca']) ? date('d/m/Y', strtotime($dados['data_inicio_cobranca'])) : '',
                '{{DATA_FIM}}' => !empty($dados['data_fim_cobranca']) ? date('d/m/Y', strtotime($dados['data_fim_cobranca'])) : '',
                '{{DIA_VENCIMENTO}}' => $diaVencimento,
                '{{MESES_VIGENCIA}}' => $mesesVigencia,
                '{{DESCRICAO_FISCAL}}' => $dados['descricao_fiscal'] ?? $dados['descricao_personalizada'] ?? '',
                '{{ISS_RETIDO}}' => (isset($dados['iss_retido']) && $dados['iss_retido'] == '1') ? 'Sim' : 'Não',
                '{{DATA_ATUAL}}' => date('d/m/Y'),
                '{{CIDADE_DATA}}' => $nomeCidade . ', ' . date('d/m/Y'),
                '{{TEXTO_PERSONALIZADO}}' => '',

                // Company / Emissor
                '{{EMPRESA_NOME}}' => $empresa['razao_social'] ?? '',
                '{{RAZAO_SOCIAL}}' => $empresa['razao_social'] ?? '', // Alias
                '{{NOME_FANTASIA}}' => $empresa['nome_fantasia'] ?? '',
                '{{EMPRESA_CNPJ}}' => formatCpfCnpj_Preview($empresa['cnpj'] ?? ''),
                '{{CNPJ_EMISSOR}}' => formatCpfCnpj_Preview($empresa['cnpj'] ?? ''), // Alias
                '{{EMPRESA_ENDERECO}}' => ($empresa['endereco'] ?? '') . ', ' . ($empresa['numero'] ?? '') . ' - ' . ($empresa['bairro'] ?? ''),
                '{{EMPRESA_CIDADE}}' => $nomeCidade,
                '{{EMPRESA_UF}}' => $empresa['uf'] ?? '',
                '{{EMPRESA_TELEFONE}}' => $empresa['telefone'] ?? '',
                '{{EMPRESA_EMAIL}}' => '',
                '{{EMPRESA_IE}}' => $empresa['inscricao_estadual'] ?? '',
                '{{EMPRESA_IM}}' => $empresa['inscricao_municipal'] ?? '',
            ];

            $id_pet_actual = $dados['id_pet'] ?? $_POST['id_pet'] ?? null;
            if (AppHelper::isVetMode() && !empty($id_pet_actual)) {
                $vars = array_merge($vars, AppHelper::gerarVariaveisVacinas($link, $id_pet_actual));
            }

            // Filter only used vars? Or return all?
            // Let's filter to only show relevant ones, by checking strpos
            $used_vars = [];
            foreach ($vars as $key => $val) {
                if (strpos($texto, $key) !== false) {
                    $used_vars[] = ['key' => $key, 'label' => str_replace(['{{', '}}', '_'], ['', '', ' '], $key), 'value' => $val];
                }
            }

            $response['success'] = true;
            $response['data'] = $used_vars;
            break;

        case 'salvar_modelo_documento':
            $id = $_POST['id'] ?? '';
            $titulo = mysqli_real_escape_string($link, $_POST['titulo'] ?? '');
            $conteudo = mysqli_real_escape_string($link, $_POST['conteudo'] ?? '');
            $tipo = mysqli_real_escape_string($link, $_POST['tipo'] ?? 'Geral');

            if (empty($titulo)) {
                $response['message'] = "Título é obrigatório.";
                break;
            }

            if (!empty($id)) {
                $id = mysqli_real_escape_string($link, $id);
                $query = "UPDATE ModelosDocumentos SET titulo='$titulo', conteudo='$conteudo', tipo='$tipo' WHERE id_modelo='$id'";
            } else {
                $query = "INSERT INTO ModelosDocumentos (titulo, conteudo, tipo) VALUES ('$titulo', '$conteudo', '$tipo')";
            }

            if (DBExecute($link, $query)) {
                $response['success'] = true;
                $response['message'] = "Modelo salvo com sucesso!";
            } else {
                $response['message'] = "Erro ao salvar modelo: " . mysqli_error($link);
            }
            break;


        case 'excluir_modelo_documento':
            $id = $_POST['id'] ?? '';
            if (empty($id)) {
                $response['message'] = "ID obrigatório.";
                break;
            }
            $id = mysqli_real_escape_string($link, $id);
            // Soft delete
            $query = "UPDATE ModelosDocumentos SET ativo = 0 WHERE id_modelo = '$id'";
            if (DBExecute($link, $query)) {
                $response['success'] = true;
                $response['message'] = "Modelo excluído com sucesso!";
            } else {
                $response['message'] = "Erro ao excluir: " . mysqli_error($link);
            }
            break;

        case 'get_documentos_emitidos':
            $id_atendimento = $_POST['id_atendimento'] ?? 0;
            $id_recorrencia = $_POST['id_recorrencia'] ?? 0;

            if (!$id_atendimento && !$id_recorrencia) {
                $response['message'] = "ID Atendimento ou Recorrência obrigatório.";
            } else {
                $id_atendimento = mysqli_real_escape_string($link, $id_atendimento);
                $id_recorrencia = mysqli_real_escape_string($link, $id_recorrencia);

                $whereClause = "";
                if ($id_atendimento) {
                    $whereClause = "d.id_atendimento = '$id_atendimento'";
                } elseif ($id_recorrencia) {
                    $whereClause = "d.id_recorrencia = '$id_recorrencia'";
                }

                $query = "SELECT d.*, u.nome as nome_emissor 
                          FROM DocumentosEmitidos d
                          LEFT JOIN Usuarios u ON d.usuario_emissor = u.id_usuario
                          WHERE $whereClause
                          ORDER BY d.data_emissao DESC";
                $result = DBExecute($link, $query);
                $docs = [];
                if ($result) {
                    while ($row = mysqli_fetch_assoc($result)) {
                        $docs[] = $row;
                    }
                    $response['success'] = true;
                    $response['data'] = $docs;
                } else {
                    $response['message'] = "Erro ao buscar documentos: " . mysqli_error($link);
                }
            }
            break;

        case 'save_document_emitted':
            // Logic duplicated/adapted from documento_print.php to support AJAX saving without opening new tab
            $id_atendimento = $_POST['id_atendimento'] ?? 0;
            $id_recorrencia = $_POST['id_recorrencia'] ?? 0;
            $id_modelo = $_POST['id_modelo'] ?? 0;
            $titulo_custom = $_POST['titulo_custom'] ?? '';
            $overrides = $_POST['overrides'] ?? [];

            if ((!$id_atendimento && !$id_recorrencia) || !$id_modelo) {
                $response['message'] = "Parâmetros inválidos.";
                break;
            }

            $id_atendimento = mysqli_real_escape_string($link, $id_atendimento);
            $id_recorrencia = mysqli_real_escape_string($link, $id_recorrencia);
            $id_modelo = mysqli_real_escape_string($link, $id_modelo);

            // 1. Fetch Data (Similar to documento_print.php)
            $dados = [];
            if ($id_atendimento) {
                $q = "SELECT a.*, p.id_cliente as pet_id_cliente, 
                        p.nome as nome_pet, p.especie, p.raca, p.sexo, p.peso as peso_pet, p.data_nascimento as nascimento,
                        c.id_cliente as client_id_final, c.nome as nome_tutor, c.cpf_cnpj as cpf_tutor, c.endereco as endereco_tutor, c.email as email_tutor, c.telefone as telefone_tutor,
                        v.nome as nome_vet, v.crmv as crmv_vet
                        FROM Atendimentos a
                        LEFT JOIN Pets p ON a.id_pet = p.id_pet
                        LEFT JOIN Clientes c ON p.id_cliente = c.id_cliente
                        LEFT JOIN Veterinarios v ON a.id_vet = v.id_vet
                        WHERE a.id_atendimento = '$id_atendimento'";
                $r = DBExecute($link, $q);
                $dados = mysqli_fetch_assoc($r);
                $dados['id_cliente'] = $dados['pet_id_cliente'] ?? $dados['client_id_final'];
            } elseif ($id_recorrencia) {
                $q = "SELECT r.*, r.id_cliente as rec_id_cliente,
                        c.*, c.id_cliente as client_id_final, c.nome as nome_tutor, c.cpf_cnpj as cpf_tutor, c.endereco as endereco_tutor, c.email as email_tutor, c.telefone as telefone_tutor,
                        s.nome_servico
                        FROM Recorrencias r
                        LEFT JOIN Clientes c ON r.id_cliente = c.id_cliente
                        LEFT JOIN Servicos s ON r.id_servico = s.id_servico
                        WHERE r.id_recorrencia = '$id_recorrencia'";
                $r = DBExecute($link, $q);
                $dados = mysqli_fetch_assoc($r);
                $dados['id_cliente'] = $dados['rec_id_cliente'] ?? $dados['client_id_final'];

                // Defaults
                $dados['nome_pet'] = 'N/A';
                $dados['especie'] = 'N/A';
                $dados['raca'] = 'N/A';
                $dados['sexo'] = 'N/A';
                $dados['nome_vet'] = 'N/A';
                $dados['crmv_vet'] = 'N/A';
                $dados['nascimento'] = null;
            }

            // 2. Fetch Model
            $q_mod = "SELECT * FROM ModelosDocumentos WHERE id_modelo = '$id_modelo'";
            $r_mod = DBExecute($link, $q_mod);
            $modelo = mysqli_fetch_assoc($r_mod);

            // 3. Variables
            $idade = 'N/I';
            $data_nascimento = '';
            if (!empty($dados['nascimento'])) {
                $nasc = new DateTime($dados['nascimento']);
                $hoje = new DateTime();
                $diff = $hoje->diff($nasc);
                $idade = $diff->y . ' anos';
                if ($diff->y < 1)
                    $idade = $diff->m . ' meses';
                $data_nascimento = date('d/m/Y', strtotime($dados['nascimento']));
            }

            // Helper for CPF
            if (!function_exists('formatCpfCnpj_App')) {
                function formatCpfCnpj_App($pCpfCnpj)
                {
                    $cnpj_cpf = preg_replace("/\D/", '', $pCpfCnpj);
                    if (strlen($cnpj_cpf) === 11)
                        return preg_replace("/(\d{3})(\d{3})(\d{3})(\d{2})/", "\$1.\$2.\$3-\$4", $cnpj_cpf);
                    if (strlen($cnpj_cpf) === 14)
                        return preg_replace("/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/", "\$1.\$2.\$3/\$4-\$5", $cnpj_cpf);
                    return $pCpfCnpj;
                }
            }

            // Config for Logo/City
            $q_conf = "SELECT * FROM ConfiguracoesEmissor LIMIT 1";
            $r_conf = DBExecute($link, $q_conf);
            $empresa = mysqli_fetch_assoc($r_conf);

            $nomeCidade = 'São Paulo';
            if (!empty($empresa['codigo_municipio'])) {
                $ibgeCidade = AppHelper::getCidadePorCodigo($empresa['codigo_municipio']);
                if ($ibgeCidade)
                    $nomeCidade = $ibgeCidade;
            }

            $logo_url = '';
            if (!empty($empresa['logo_url'])) {
                $logo_url = (preg_match('/^https?:\/\//i', $empresa['logo_url'])) ? $empresa['logo_url'] : ('../../' . $empresa['logo_url']);
            } else {
                $logo_url = '../../assets/img/logo_dino.png';
            }

            // Endereço Completo do Cliente
            $enderecoCompleto = trim($dados['endereco_tutor'] ?? $dados['endereco'] ?? '');
            if (!empty($dados['numero'])) {
                $enderecoCompleto .= ', ' . $dados['numero'];
            }
            if (!empty($dados['complemento'])) {
                $enderecoCompleto .= ' - ' . $dados['complemento'];
            }
            if (!empty($dados['bairro'])) {
                $enderecoCompleto .= ', Bairro ' . $dados['bairro'];
            }
            if (!empty($dados['uf'])) {
                $enderecoCompleto .= ' - ' . $dados['uf'];
            }
            if (!empty($dados['cep'])) {
                $enderecoCompleto .= ', CEP: ' . $dados['cep'];
            }

            // Dia do Vencimento
            $diaVencimento = '';
            if (!empty($dados['dia_vencimento'])) {
                $diaVencimento = str_pad($dados['dia_vencimento'], 2, '0', STR_PAD_LEFT);
            } elseif (!empty($dados['data_inicio_cobranca'])) {
                $diaVencimento = date('d', strtotime($dados['data_inicio_cobranca']));
            }

            // Vigência em Meses
            $mesesVigencia = '12';
            if (!empty($dados['data_inicio_cobranca']) && !empty($dados['data_fim_cobranca'])) {
                try {
                    $d1 = new DateTime($dados['data_inicio_cobranca']);
                    $d2 = new DateTime($dados['data_fim_cobranca']);
                    $diffVig = $d1->diff($d2);
                    $totM = ($diffVig->y * 12) + $diffVig->m;
                    if ($totM > 0) $mesesVigencia = (string)$totM;
                } catch (Exception $eVig) {}
            }

            $nomeCliente = $dados['nome_tutor'] ?? $dados['nome'] ?? '';
            $cpfCnpjCliente = formatCpfCnpj_App($dados['cpf_tutor'] ?? $dados['cpf_cnpj'] ?? '');
            $ieCliente = $dados['inscricao_estadual'] ?? '';
            $imCliente = $dados['inscricao_municipal'] ?? '';
            $valorContratoFmt = isset($dados['valor_sugerido_recorrencia']) ? 'R$ ' . number_format($dados['valor_sugerido_recorrencia'], 2, ',', '.') : '';

            $vars = [
                '{{DATA_ATUAL}}' => date('d/m/Y'),
                '{{HORA_ATUAL}}' => date('H:i'),
                '{{CIDADE_DATA}}' => $nomeCidade . ', ' . date('d/m/Y'),
                '{{LOGO_URL}}' => $logo_url,

                // Company / Emissor
                '{{EMPRESA_NOME}}' => $empresa['razao_social'] ?? '',
                '{{RAZAO_SOCIAL}}' => $empresa['razao_social'] ?? '',
                '{{NOME_FANTASIA}}' => $empresa['nome_fantasia'] ?? '',
                '{{EMPRESA_CNPJ}}' => formatCpfCnpj_App($empresa['cnpj'] ?? ''),
                '{{CNPJ_EMISSOR}}' => formatCpfCnpj_App($empresa['cnpj'] ?? ''),
                '{{EMPRESA_ENDERECO}}' => ($empresa['endereco'] ?? '') . ', ' . ($empresa['numero'] ?? '') . ' - ' . ($empresa['bairro'] ?? ''),
                '{{EMPRESA_CIDADE}}' => $nomeCidade,
                '{{EMPRESA_UF}}' => $empresa['uf'] ?? '',
                '{{EMPRESA_TELEFONE}}' => $empresa['telefone'] ?? '',
                '{{EMPRESA_EMAIL}}' => '',
                '{{EMPRESA_IE}}' => $empresa['inscricao_estadual'] ?? '',
                '{{EMPRESA_IM}}' => $empresa['inscricao_municipal'] ?? '',

                '{{NOME_TUTOR}}' => $nomeCliente,
                '{{NOME_CLIENTE}}' => $nomeCliente,
                '{{RAZAO_SOCIAL_CLIENTE}}' => $nomeCliente,
                '{{CPF_TUTOR}}' => $cpfCnpjCliente,
                '{{CPF_CNPJ_CLIENTE}}' => $cpfCnpjCliente,
                '{{CPF_CLIENTE}}' => $cpfCnpjCliente,
                '{{CNPJ_CLIENTE}}' => $cpfCnpjCliente,
                '{{IE_CLIENTE}}' => $ieCliente,
                '{{INSCRICAO_ESTADUAL_CLIENTE}}' => $ieCliente,
                '{{IM_CLIENTE}}' => $imCliente,
                '{{INSCRICAO_MUNICIPAL_CLIENTE}}' => $imCliente,
                '{{ENDERECO_TUTOR}}' => $enderecoCompleto,
                '{{ENDERECO_CLIENTE}}' => $enderecoCompleto,
                '{{LOGRADOURO_CLIENTE}}' => $dados['endereco_tutor'] ?? $dados['endereco'] ?? '',
                '{{NUMERO_CLIENTE}}' => $dados['numero'] ?? '',
                '{{BAIRRO_CLIENTE}}' => $dados['bairro'] ?? '',
                '{{COMPLEMENTO_CLIENTE}}' => $dados['complemento'] ?? '',
                '{{CEP_CLIENTE}}' => $dados['cep'] ?? '',
                '{{UF_CLIENTE}}' => $dados['uf'] ?? '',
                '{{EMAIL_CLIENTE}}' => $dados['email_tutor'] ?? $dados['email'] ?? '',
                '{{TELEFONE_CLIENTE}}' => $dados['telefone_tutor'] ?? $dados['telefone'] ?? '',
                '{{NOME_PET}}' => $dados['nome_pet'],
                '{{ESPECIE_PET}}' => $dados['especie'],
                '{{RACA_PET}}' => $dados['raca'],
                '{{NASCIMENTO_PET}}' => $data_nascimento,
                '{{IDADE_PET}}' => $idade,
                '{{PESO_PET}}' => $dados['peso'] ?? $dados['peso_pet'] ?? '',
                '{{SEXO_PET}}' => $dados['sexo'],
                '{{NOME_VET}}' => $dados['nome_vet'],
                '{{CRMV_VET}}' => $dados['crmv_vet'],
                '{{SERVICO_NOME}}' => $dados['nome_servico'] ?? '',
                '{{VALOR_CONTRATO}}' => $valorContratoFmt,
                '{{VALOR_RECORRENTE}}' => $valorContratoFmt,
                '{{DATA_INICIO}}' => !empty($dados['data_inicio_cobranca']) ? date('d/m/Y', strtotime($dados['data_inicio_cobranca'])) : '',
                '{{DATA_FIM}}' => !empty($dados['data_fim_cobranca']) ? date('d/m/Y', strtotime($dados['data_fim_cobranca'])) : '',
                '{{DIA_VENCIMENTO}}' => $diaVencimento,
                '{{MESES_VIGENCIA}}' => $mesesVigencia,
                '{{DESCRICAO_FISCAL}}' => $dados['descricao_fiscal'] ?? $dados['descricao_personalizada'] ?? '',
                '{{ISS_RETIDO}}' => (isset($dados['iss_retido']) && $dados['iss_retido'] == '1') ? 'Sim' : 'Não',
                '{{TEXTO_PERSONALIZADO}}' => '',
            ];

            $id_pet_actual = $dados['id_pet'] ?? $_POST['id_pet'] ?? null;
            if (AppHelper::isVetMode() && !empty($id_pet_actual)) {
                $vars = array_merge($vars, AppHelper::gerarVariaveisVacinas($link, $id_pet_actual));
            }

            // Overrides
            if (is_array($overrides)) {
                foreach ($overrides as $key => $val) {
                    if (array_key_exists($key, $vars)) {
                        $vars[$key] = $val;
                    }
                }
            }

            // Replace
            $conteudo_final = $modelo['conteudo'];
            foreach ($vars as $key => $val) {
                $conteudo_final = str_replace($key, $val, $conteudo_final);
            }

            // Title
            $titulo_final = !empty($titulo_custom) ? $titulo_custom : $modelo['titulo'];

            // Save
            $id_cliente_val = $dados['id_cliente'] ?? 'NULL';
            $id_pet_val = isset($dados['id_pet']) ? $dados['id_pet'] : 'NULL';
            $id_atend_val = $id_atendimento ? $id_atendimento : 'NULL';
            $id_rec_val = $id_recorrencia ? $id_recorrencia : 'NULL';
            $usuario_id = $_SESSION['usuario_id'] ?? 'NULL';
            $tipo = mysqli_real_escape_string($link, $modelo['tipo']);
            $conteudo_html_safe = mysqli_real_escape_string($link, $conteudo_final);
            $texto_personalizado_safe = mysqli_real_escape_string($link, $vars['{{TEXTO_PERSONALIZADO}}'] ?? '');
            $titulo_final_safe = mysqli_real_escape_string($link, $titulo_final);

            $qSave = "INSERT INTO DocumentosEmitidos (id_cliente, id_pet, id_atendimento, id_recorrencia, titulo, tipo, conteudo_html, texto_personalizado, data_emissao, usuario_emissor)
                      VALUES ('$id_cliente_val', $id_pet_val, $id_atend_val, $id_rec_val, '$titulo_final_safe', '$tipo', '$conteudo_html_safe', '$texto_personalizado_safe', NOW(), $usuario_id)";

            if (DBExecute($link, $qSave)) {
                $response['success'] = true;
                $response['message'] = "Documento salvo no histórico.";
            } else {
                $response['message'] = "Erro ao salvar: " . mysqli_error($link);
            }
            break;

        case 'excluir_documento_emitido':
            $id = $_POST['id_documento'] ?? 0;
            if (!$id) {
                $response['message'] = "ID obrigatório.";
            } else {
                $id = mysqli_real_escape_string($link, $id);
                $query = "DELETE FROM DocumentosEmitidos WHERE id_documento_emitido = '$id'";
                if (DBExecute($link, $query)) {
                    $response['success'] = true;
                    $response['message'] = "Documento excluído com sucesso!";
                } else {
                    $response['message'] = "Erro ao excluir: " . mysqli_error($link);
                }
            }
            break;

        case 'verificar_vinculos_prontuario':
            $id_atendimento = $_POST['id_atendimento'] ?? 0;
            if (!$id_atendimento) {
                $response['message'] = "ID do atendimento é obrigatório.";
                break;
            }
            $id_atendimento = (int)$id_atendimento;

            // Verificar se o atendimento existe
            $qAtend = "SELECT id_atendimento, id_pet, data_atendimento, queixa_principal FROM Atendimentos WHERE id_atendimento = $id_atendimento";
            $resAtend = DBExecute($link, $qAtend);
            if (!$resAtend || mysqli_num_rows($resAtend) === 0) {
                $response['message'] = "Atendimento não encontrado.";
                break;
            }
            $atendRow = mysqli_fetch_assoc($resAtend);

            // Contar receitas
            $qRec = "SELECT COUNT(*) as total FROM Receitas WHERE id_atendimento = $id_atendimento";
            $rRec = DBExecute($link, $qRec);
            $totalReceitas = ($rRec && $row = mysqli_fetch_assoc($rRec)) ? (int)$row['total'] : 0;

            // Contar anexos
            $qAnx = "SELECT COUNT(*) as total FROM AtendimentoArquivos WHERE id_atendimento = $id_atendimento";
            $rAnx = DBExecute($link, $qAnx);
            $totalAnexos = ($rAnx && $row = mysqli_fetch_assoc($rAnx)) ? (int)$row['total'] : 0;

            // Contar documentos emitidos
            $qDoc = "SELECT COUNT(*) as total FROM DocumentosEmitidos WHERE id_atendimento = $id_atendimento";
            $rDoc = DBExecute($link, $qDoc);
            $totalDocumentos = ($rDoc && $row = mysqli_fetch_assoc($rDoc)) ? (int)$row['total'] : 0;

            $totalVinculos = $totalReceitas + $totalAnexos + $totalDocumentos;

            $response['success'] = true;
            $response['data'] = [
                'id_atendimento' => $id_atendimento,
                'id_pet' => (int)$atendRow['id_pet'],
                'data_atendimento' => $atendRow['data_atendimento'],
                'queixa_principal' => $atendRow['queixa_principal'],
                'receitas' => $totalReceitas,
                'anexos' => $totalAnexos,
                'documentos' => $totalDocumentos,
                'total_vinculos' => $totalVinculos
            ];
            break;

        case 'excluir_prontuario':
            $id_atendimento = $_POST['id_atendimento'] ?? 0;
            if (!$id_atendimento) {
                $response['message'] = "ID do atendimento é obrigatório.";
                break;
            }
            $id_atendimento = (int)$id_atendimento;

            // Verificar se o atendimento existe
            $qAtend = "SELECT id_atendimento, id_pet FROM Atendimentos WHERE id_atendimento = $id_atendimento";
            $resAtend = DBExecute($link, $qAtend);
            if (!$resAtend || mysqli_num_rows($resAtend) === 0) {
                $response['message'] = "Prontuário/Atendimento não encontrado.";
                break;
            }
            $atendRow = mysqli_fetch_assoc($resAtend);
            $id_pet = (int)$atendRow['id_pet'];

            // 1. Excluir documentos emitidos vinculados
            DBExecute($link, "DELETE FROM DocumentosEmitidos WHERE id_atendimento = $id_atendimento");

            // 2. Excluir arquivos anexados e seus registros em Arquivos
            $qArquivos = "SELECT id_arquivo FROM AtendimentoArquivos WHERE id_atendimento = $id_atendimento";
            $rArquivos = DBExecute($link, $qArquivos);
            $idsArquivos = [];
            if ($rArquivos) {
                while ($arq = mysqli_fetch_assoc($rArquivos)) {
                    $idsArquivos[] = (int)$arq['id_arquivo'];
                }
            }
            DBExecute($link, "DELETE FROM AtendimentoArquivos WHERE id_atendimento = $id_atendimento");
            if (!empty($idsArquivos)) {
                $idsArquivosList = implode(',', $idsArquivos);
                DBExecute($link, "DELETE FROM Arquivos WHERE id_arquivo IN ($idsArquivosList)");
            }

            // 3. Excluir receitas e itens de receita
            $qReceitas = "SELECT id_receita FROM Receitas WHERE id_atendimento = $id_atendimento";
            $rReceitas = DBExecute($link, $qReceitas);
            $idsReceitas = [];
            if ($rReceitas) {
                while ($rec = mysqli_fetch_assoc($rReceitas)) {
                    $idsReceitas[] = (int)$rec['id_receita'];
                }
            }
            if (!empty($idsReceitas)) {
                $idsReceitasList = implode(',', $idsReceitas);
                DBExecute($link, "DELETE FROM ItensReceita WHERE id_receita IN ($idsReceitasList)");
            }
            DBExecute($link, "DELETE FROM Receitas WHERE id_atendimento = $id_atendimento");

            // 4. Excluir o próprio atendimento
            $qDeleteAtend = "DELETE FROM Atendimentos WHERE id_atendimento = $id_atendimento";
            if (DBExecute($link, $qDeleteAtend)) {
                $response['success'] = true;
                $response['message'] = "Prontuário excluído com sucesso!";
                $response['redirect_url'] = "pet_detalhes.php?id=" . $id_pet . "#historico";
            } else {
                $response['message'] = "Erro ao excluir prontuário: " . mysqli_error($link);
            }
            break;


        // --- GESTÃO DE USUÁRIOS ---
        case 'get_colaboradores_simples':
            $res = DBExecute($link, "SELECT id_vet, nome, funcao, crmv FROM Veterinarios ORDER BY nome ASC");
            $colabs = [];
            if ($res) {
                while ($c = mysqli_fetch_assoc($res)) {
                    $colabs[] = $c;
                }
            }
            $response['success'] = true;
            $response['data'] = $colabs;
            break;

        case 'get_usuarios':
            $checkCol = DBExecute($link, "SHOW COLUMNS FROM Usuarios LIKE 'id_colaborador'");
            $hasColabCol = ($checkCol && mysqli_num_rows($checkCol) > 0);

            if ($hasColabCol) {
                $query = "SELECT u.id_usuario, u.nome, u.email, u.nivel_acesso, u.id_colaborador, 
                                 v.nome AS nome_colaborador, v.crmv, v.funcao AS funcao_colaborador
                          FROM Usuarios u
                          LEFT JOIN Veterinarios v ON u.id_colaborador = v.id_vet
                          ORDER BY u.nome ASC";
            } else {
                $query = "SELECT id_usuario, nome, email, nivel_acesso, NULL AS id_colaborador, NULL AS nome_colaborador FROM Usuarios ORDER BY nome ASC";
            }
            $result = DBExecute($link, $query);
            $usuarios = [];
            if ($result) {
                while ($row = mysqli_fetch_assoc($result)) {
                    $usuarios[] = $row;
                }
                $response['success'] = true;
                $response['data'] = $usuarios;
            } else {
                $response['message'] = "Erro ao buscar usuários: " . mysqli_error($link);
            }
            break;

        case 'save_usuario':
            $id_usuario = $_POST['id_usuario'] ?? '';
            $nome = mysqli_real_escape_string($link, $_POST['nome'] ?? '');
            $email = mysqli_real_escape_string($link, $_POST['email'] ?? '');
            $senha = $_POST['senha'] ?? '';
            $nivel_acesso = mysqli_real_escape_string($link, $_POST['nivel_acesso'] ?? 'admin');
            $id_colaborador = !empty($_POST['id_colaborador']) ? (int) $_POST['id_colaborador'] : null;
            $id_colaborador_sql = $id_colaborador ? $id_colaborador : "NULL";

            if (empty($nome) || empty($email)) {
                $response['message'] = "Nome e Email são obrigatórios.";
                break;
            }

            // Checa suporte à coluna id_colaborador
            $checkCol = DBExecute($link, "SHOW COLUMNS FROM Usuarios LIKE 'id_colaborador'");
            $hasColabCol = ($checkCol && mysqli_num_rows($checkCol) > 0);

            if (!empty($id_usuario)) {
                // Update
                $id_usuario = mysqli_real_escape_string($link, $id_usuario);
                $query = "UPDATE Usuarios SET nome='$nome', email='$email', nivel_acesso='$nivel_acesso'";
                if ($hasColabCol) {
                    $query .= ", id_colaborador=$id_colaborador_sql";
                }

                if (!empty($senha)) {
                    $senhaHash = password_hash($senha, PASSWORD_DEFAULT);
                    $query .= ", senha='$senhaHash'";
                }

                $query .= " WHERE id_usuario='$id_usuario'";
            } else {
                // Insert
                if (empty($senha)) {
                    $response['message'] = "Senha é obrigatória para novos usuários.";
                    break;
                }
                $senhaHash = password_hash($senha, PASSWORD_DEFAULT);
                if ($hasColabCol) {
                    $query = "INSERT INTO Usuarios (nome, email, senha, nivel_acesso, id_colaborador) VALUES ('$nome', '$email', '$senhaHash', '$nivel_acesso', $id_colaborador_sql)";
                } else {
                    $query = "INSERT INTO Usuarios (nome, email, senha, nivel_acesso) VALUES ('$nome', '$email', '$senhaHash', '$nivel_acesso')";
                }
            }

            if (DBExecute($link, $query)) {
                $response['success'] = true;
                $response['message'] = "Usuário salvo com sucesso!";

                // Atualiza sessão caso o usuário alterado seja o usuário atual
                if (session_status() === PHP_SESSION_NONE) {
                    session_start();
                }
                if (!empty($_SESSION['usuario_id']) && (int) $_SESSION['usuario_id'] === (int) $id_usuario) {
                    $_SESSION['usuario_nome'] = $_POST['nome'] ?? $_SESSION['usuario_nome'];
                    $_SESSION['usuario_email'] = $_POST['email'] ?? $_SESSION['usuario_email'];
                    $_SESSION['nivel_acesso'] = $nivel_acesso;
                    $_SESSION['id_colaborador'] = $id_colaborador;
                }
            } else {
                // Check for duplicate email error
                if (mysqli_errno($link) == 1062) {
                    $response['message'] = "Erro: Este email já está em uso.";
                } else {
                    $response['message'] = "Erro ao salvar usuário: " . mysqli_error($link);
                }
            }
            break;

        case 'excluir_usuario':
            $id_usuario = $_POST['id_usuario'] ?? '';
            if (empty($id_usuario)) {
                $response['message'] = "ID do usuário é obrigatório.";
                break;
            }
            $id_usuario = mysqli_real_escape_string($link, $id_usuario);

            // Prevent deleting self? (Optional but good practice)
            // But session handling is simpler here. 
            // Just delete.
            $query = "DELETE FROM Usuarios WHERE id_usuario='$id_usuario'";

            if (DBExecute($link, $query)) {
                $response['success'] = true;
                $response['message'] = "Usuário excluído com sucesso!";
            } else {
                $response['message'] = "Erro ao excluir usuário: " . mysqli_error($link);
            }
            break;

        case 'desvincular_gmail':
            $query = "UPDATE ConfiguracoesEmissor SET google_oauth_email = NULL, google_oauth_refresh_token = NULL";
            if (DBExecute($link, $query)) {
                $response['success'] = true;
                $response['message'] = "E-mail desvinculado com sucesso!";
            } else {
                $response['message'] = "Erro ao desvincular e-mail: " . mysqli_error($link);
            }
            break;

        case 'enviar_fatura_email':
            $id_fatura = $_POST['id_fatura'] ?? null;
            if (empty($id_fatura)) {
                $response['message'] = "ID da fatura é obrigatório.";
                break;
            }

            $idFatura_safe = mysqli_real_escape_string($link, $id_fatura);

            // 1. Busca fatura e e-mail do cliente
            $query = "SELECT F.*, C.nome AS nome_cliente, C.email AS email_cliente 
                      FROM Faturas F JOIN Clientes C ON F.id_cliente = C.id_cliente 
                      WHERE F.id_fatura = '$idFatura_safe'";
            $result = DBExecute($link, $query);
            $fatura = mysqli_fetch_assoc($result);

            if (!$fatura) {
                $response['message'] = "Fatura não encontrada.";
                break;
            }

            if (empty($fatura['email_cliente'])) {
                $response['message'] = "Erro: O cliente " . htmlspecialchars($fatura['nome_cliente']) . " não possui e-mail cadastrado.";
                break;
            }

            // 2. Busca configurações da empresa
            $query_config = "SELECT * FROM ConfiguracoesEmissor LIMIT 1";
            $res_config = DBExecute($link, $query_config);
            $config_emissor = mysqli_fetch_assoc($res_config);

            if (!$config_emissor || empty($config_emissor['google_oauth_email'])) {
                $response['message'] = "Erro: Integração de e-mail de envio (Gmail) não configurada ou inativa.";
                break;
            }

            // 3. Gera token_acesso se estiver em branco
            $token = $fatura['token_acesso'] ?? '';
            if (empty($token)) {
                $token = bin2hex(random_bytes(16));
                $token_safe = mysqli_real_escape_string($link, $token);
                $query_update_token = "UPDATE Faturas SET token_acesso = '$token_safe' WHERE id_fatura = '$idFatura_safe'";
                DBExecute($link, $query_update_token);
            }

            // 4. Busca itens da fatura
            $items = [];
            $query_items = "SELECT I.*, S.nome_servico FROM ItensFatura I JOIN Servicos S ON I.id_servico = S.id_servico WHERE I.id_fatura = '$idFatura_safe'";
            $res_items = DBExecute($link, $query_items);
            while ($row = mysqli_fetch_assoc($res_items)) {
                $items[] = $row;
            }

            // Calcula total líquido
            $calcTotals = AppHelper::calculateFaturaTotals($link, $id_fatura);
            $valorLiquidoFatura = $calcTotals['valor_liquido'];

            // 5. Verifica se existe NFS-e emitida com sucesso
            $nfsePdfLink = "";
            $nfseXmlLink = "";
            $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https" : "http";
            $host = $_SERVER['HTTP_HOST'];

            $queryNfse = "SELECT url_pdf, id_emissao FROM NfseEmissoes WHERE id_fatura = '$idFatura_safe' AND status = 'concluido' ORDER BY id_emissao DESC LIMIT 1";
            $resNfse = DBExecute($link, $queryNfse);
            if ($resNfse && mysqli_num_rows($resNfse) > 0) {
                $nfse = mysqli_fetch_assoc($resNfse);
                $nfsePdfLink = $nfse['url_pdf'] ?? "";
                $nfseXmlLink = "$protocol://$host/dinovatech/ver_nfse_xml.php?id=" . $nfse['id_emissao'];
            }

            // 6. Busca anexos vinculados (FaturaArquivos -> Arquivos)
            $attachments = [];
            $query_arquivos = "SELECT A.nome_original, A.url_publica, A.tipo_mime 
                               FROM Arquivos A 
                               JOIN FaturaArquivos FA ON A.id_arquivo = FA.id_arquivo 
                               WHERE FA.id_fatura = '$idFatura_safe'";
            $res_arquivos = DBExecute($link, $query_arquivos);
            while ($arq = mysqli_fetch_assoc($res_arquivos)) {
                $fileContent = @file_get_contents($arq['url_publica']);
                if ($fileContent !== false) {
                    $attachments[] = [
                        'name' => $arq['nome_original'],
                        'data' => $fileContent,
                        'mime' => $arq['tipo_mime']
                    ];
                }
            }

            // 7. Assunto e Corpo do E-mail
            $subject = "Fatura #" . $fatura['id_fatura'] . " - " . ($config_emissor['nome_fantasia'] ?? 'Dinovatech');
            $htmlBody = "";

            if (!empty($config_emissor['email_fatura_template_id'])) {
                $tempId = (int)$config_emissor['email_fatura_template_id'];
                $qTemp = "SELECT titulo, conteudo FROM ModelosDocumentos WHERE id_modelo = $tempId";
                $rTemp = DBExecute($link, $qTemp);
                if ($rTemp && mysqli_num_rows($rTemp) > 0) {
                    $templateData = mysqli_fetch_assoc($rTemp);
                    $subject = $templateData['titulo'] . " #" . $fatura['id_fatura'];
                    $htmlBody = $templateData['conteudo'];
                }
            }

            // Fallback premium template if not set
            if (empty($htmlBody)) {
                $htmlBody = '
                <div style="font-family: \'Helvetica Neue\', Helvetica, Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 30px; border: 1px solid #e5e7eb; border-radius: 12px; background-color: #ffffff; box-shadow: 0 4px 6px rgba(0,0,0,0.05);">
                    <div style="text-align: center; border-bottom: 2px solid #0891b2; padding-bottom: 20px; margin-bottom: 25px;">
                        <h2 style="color: #0891b2; font-weight: bold; margin: 0; font-size: 24px; text-transform: uppercase;">{{EMPRESA_NOME}}</h2>
                        <span style="color: #6b7280; font-size: 14px;">Documento Auxiliar de Cobrança</span>
                    </div>
                    
                    <p style="color: #4b5563; font-size: 16px; line-height: 1.6; margin-bottom: 20px;">Olá, <strong>{{NOME_CLIENTE}}</strong>!</p>
                    <p style="color: #4b5563; font-size: 15px; line-height: 1.6; margin-bottom: 20px;">Sua fatura foi emitida e já está disponível para visualização e pagamento. Veja os detalhes abaixo:</p>
                    
                    <div style="background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 20px; margin-bottom: 30px;">
                        <table style="width: 100%; font-size: 14px; border-collapse: collapse; color: #334155;">
                            <tr>
                                <td style="padding: 6px 0; font-weight: 600;">Código da Fatura:</td>
                                <td style="padding: 6px 0; text-align: right; font-family: monospace;">#{{FATURA_ID}}</td>
                            </tr>
                            <tr>
                                <td style="padding: 6px 0; font-weight: 600;">Data de Emissão:</td>
                                <td style="padding: 6px 0; text-align: right;">' . date('d/m/Y', strtotime($fatura['data_emissao'])) . '</td>
                            </tr>
                            <tr>
                                <td style="padding: 6px 0; font-weight: 600;">Vencimento:</td>
                                <td style="padding: 6px 0; text-align: right; color: #b91c1c; font-weight: bold;">{{DATA_VENCIMENTO}}</td>
                            </tr>
                            <tr style="border-top: 1px solid #e2e8f0;">
                                <td style="padding: 12px 0 0 0; font-size: 16px; font-weight: 700; color: #0f172a;">Valor Total:</td>
                                <td style="padding: 12px 0 0 0; text-align: right; font-size: 18px; font-weight: 700; color: #0891b2;">R$ {{VALOR_FATURA}}</td>
                            </tr>
                        </table>
                    </div>

                    <div style="text-align: center; margin-bottom: 30px;">
                        <a href="{{LINK_PAGAMENTO}}" style="background-color: #0891b2; color: #ffffff; padding: 14px 30px; text-decoration: none; font-weight: bold; border-radius: 8px; display: inline-block; box-shadow: 0 4px 6px rgba(8,145,178,0.25); transition: background-color 0.2s;">Acessar Área de Pagamento (PIX / Código QR)</a>
                    </div>

                    <div style="border-top: 1px solid #e2e8f0; padding-top: 20px; font-size: 14px; color: #4b5563;">
                        <p style="margin: 0 0 10px 0; font-weight: 600;">Serviços Prestados:</p>
                        {{ITENS_FATURA}}
                    </div>
                    
                    {{BLOCO_NFSE}}
                    
                    <p style="color: #94a3b8; font-size: 12px; margin-top: 40px; border-top: 1px solid #e2e8f0; padding-top: 20px; text-align: center;">Este é um e-mail automático enviado pelo sistema. Por favor, não responda diretamente a este endereço.</p>
                </div>';
            }

            // 8. Substitui placeholders no template carregado ou no fallback
            $itemsHtml = '<ul style="margin: 0; padding-left: 20px; line-height: 1.5;">';
            foreach ($items as $item) {
                $itemsHtml .= '<li style="margin-bottom: 5px;">' . htmlspecialchars($item['nome_servico']) . ' (x' . $item['quantidade'] . ') - R$ ' . number_format($item['valor_unitario'] * $item['quantidade'], 2, ',', '.') . '</li>';
            }
            $itemsHtml .= '</ul>';

            $directPaymentLink = "$protocol://$host/cliente/fatura.php?id=" . $fatura['id_fatura'] . "&token=" . $token;
            $valorFormatado = number_format($valorLiquidoFatura, 2, ',', '.');
            $vencimentoFormatado = date('d/m/Y', strtotime($fatura['data_vencimento']));
            $empresaNome = $config_emissor['nome_fantasia'] ?? $config_emissor['razao_social'] ?? 'Dinovatech';

            $blocoNfse = "";
            if (!empty($nfsePdfLink)) {
                $blocoNfse = '
                <div style="border-top: 1px dashed #e2e8f0; margin-top: 25px; padding-top: 20px;">
                    <p style="color: #334155; font-size: 14px; font-weight: 600; margin: 0 0 10px 0;">Sua Nota Fiscal de Serviços Eletrônica (NFS-e) já foi emitida:</p>
                    <p style="margin: 5px 0; font-size: 14px;">
                        <a href="' . $nfsePdfLink . '" target="_blank" style="color: #dc2626; font-weight: 700; text-decoration: underline; margin-right: 20px;">Visualizar PDF da NFS-e</a>
                        <a href="' . $nfseXmlLink . '" target="_blank" style="color: #2563eb; font-weight: 700; text-decoration: underline;">Baixar XML</a>
                    </p>
                </div>';
            }

            $placeholders = [
                '{{NOME_CLIENTE}}' => htmlspecialchars($fatura['nome_cliente']),
                '{{CLIENTE_NOME}}' => htmlspecialchars($fatura['nome_cliente']),
                '{{VALOR_FATURA}}' => $valorFormatado,
                '{{DATA_VENCIMENTO}}' => $vencimentoFormatado,
                '{{LINK_PAGAMENTO}}' => $directPaymentLink,
                '{{LINK_NFSE_PDF}}' => $nfsePdfLink,
                '{{LINK_NFSE_XML}}' => $nfseXmlLink,
                '{{BLOCO_NFSE}}' => $blocoNfse,
                '{{ITENS_FATURA}}' => $itemsHtml,
                '{{EMPRESA_NOME}}' => htmlspecialchars($empresaNome),
                '{{FATURA_ID}}' => $fatura['id_fatura']
            ];

            $htmlBody = str_replace(array_keys($placeholders), array_values($placeholders), $htmlBody);

            // 9. Dispara o e-mail pelo helper do Gmail
            require_once __DIR__ . '/helpers/GmailHelper.php';
            try {
                GmailHelper::sendEmail($fatura['email_cliente'], $subject, $htmlBody, $attachments);
                $response['success'] = true;
                $response['message'] = "Fatura enviada por e-mail com sucesso para " . htmlspecialchars($fatura['email_cliente']) . "!";
            } catch (Exception $e) {
                $response['message'] = "Falha ao enviar e-mail: " . $e->getMessage();
            }
            break;

        // ==========================================
        // MÓDULO BANHO E TOSA: PACOTES & CONSUMO
        // ==========================================

        case 'save_pacote':
            if (!AppHelper::isVetMode()) {
                $response['message'] = "Acesso exclusivo ao Modo Vet.";
                break;
            }

            $id_pacote = $_POST['id_pacote'] ?? null;
            $nome_pacote = trim($_POST['nome_pacote'] ?? '');
            $descricao = trim($_POST['descricao'] ?? '');
            $valor_total = (float) ($_POST['valor_total'] ?? 0);
            $is_recorrente = isset($_POST['is_recorrente']) ? 1 : 0;
            $intervalo_dias = (int) ($_POST['intervalo_dias_recorrencia'] ?? 30);
            if ($intervalo_dias <= 0) $intervalo_dias = 30;
            $icone = mysqli_real_escape_string($link, !empty($_POST['icone']) ? $_POST['icone'] : 'card_giftcard');
            $imagem_url = mysqli_real_escape_string($link, $_POST['imagem_url'] ?? '');

            $itens_servico = $_POST['itens_servico'] ?? [];
            $itens_quantidade = $_POST['itens_quantidade'] ?? [];

            if (empty($nome_pacote) || $valor_total <= 0) {
                $response['message'] = "Nome do pacote e valor total válido são obrigatórios.";
                break;
            }

            if (empty($itens_servico) || !is_array($itens_servico)) {
                $response['message'] = "Adicione ao menos um serviço ao pacote.";
                break;
            }

            $nome_safe = mysqli_real_escape_string($link, $nome_pacote);
            $desc_safe = mysqli_real_escape_string($link, $descricao);

            if ($id_pacote) {
                $id_pacote_safe = (int)$id_pacote;
                $query = "UPDATE Pacotes SET 
                            nome_pacote = '$nome_safe',
                            descricao = '$desc_safe',
                            valor_total = $valor_total,
                            is_recorrente = $is_recorrente,
                            intervalo_dias_recorrencia = $intervalo_dias,
                            icone = '$icone',
                            imagem_url = '$imagem_url'
                          WHERE id_pacote = $id_pacote_safe";
                $res = DBExecute($link, $query);
            } else {
                $query = "INSERT INTO Pacotes (nome_pacote, descricao, valor_total, is_recorrente, intervalo_dias_recorrencia, icone, imagem_url, ativo) 
                          VALUES ('$nome_safe', '$desc_safe', $valor_total, $is_recorrente, $intervalo_dias, '$icone', '$imagem_url', 1)";
                $res = DBExecute($link, $query);
                $id_pacote_safe = mysqli_insert_id($link);
            }

            if ($res && $id_pacote_safe) {
                // Delete old items and insert updated ones
                DBExecute($link, "DELETE FROM PacoteItens WHERE id_pacote = $id_pacote_safe");

                for ($i = 0; $i < count($itens_servico); $i++) {
                    $id_srv = (int) $itens_servico[$i];
                    $qtd = (int) ($itens_quantidade[$i] ?? 1);
                    if ($id_srv > 0 && $qtd > 0) {
                        DBExecute($link, "INSERT INTO PacoteItens (id_pacote, id_servico, quantidade) VALUES ($id_pacote_safe, $id_srv, $qtd)");
                    }
                }

                $response['success'] = true;
                $response['message'] = $id_pacote ? "Pacote atualizado com sucesso!" : "Pacote cadastrado com sucesso!";
            } else {
                $response['message'] = "Erro ao salvar pacote: " . mysqli_error($link);
            }
            break;

        case 'delete_pacote':
            if (!AppHelper::isVetMode()) {
                $response['message'] = "Acesso exclusivo ao Modo Vet.";
                break;
            }
            $id_pacote = (int) ($_POST['id_pacote'] ?? 0);
            if ($id_pacote > 0) {
                DBExecute($link, "UPDATE Pacotes SET ativo = 0 WHERE id_pacote = $id_pacote");
                $response['success'] = true;
                $response['message'] = "Pacote inativado com sucesso!";
            } else {
                $response['message'] = "ID do pacote inválido.";
            }
            break;

        case 'vincular_cliente_pacote':
            if (!AppHelper::isVetMode()) {
                $response['message'] = "Acesso exclusivo ao Modo Vet.";
                break;
            }
            $id_cliente = (int) ($_POST['id_cliente'] ?? 0);
            $id_pacote = (int) ($_POST['id_pacote'] ?? 0);
            $id_pet = !empty($_POST['id_pet']) ? (int)$_POST['id_pet'] : null;
            $id_pet_val = $id_pet ? $id_pet : "NULL";

            if ($id_cliente <= 0 || $id_pacote <= 0) {
                $response['message'] = "Selecione o cliente e o pacote.";
                break;
            }

            // Get Pacote
            $resP = DBExecute($link, "SELECT * FROM Pacotes WHERE id_pacote = $id_pacote AND ativo = 1");
            if (!$resP || mysqli_num_rows($resP) == 0) {
                $response['message'] = "Pacote não encontrado ou inativo.";
                break;
            }
            $pacote = mysqli_fetch_assoc($resP);

            // Fetch Items
            $resIt = DBExecute($link, "SELECT * FROM PacoteItens WHERE id_pacote = $id_pacote");
            $items = [];
            while ($it = mysqli_fetch_assoc($resIt)) {
                $items[] = $it;
            }

            if (empty($items)) {
                $response['message'] = "Este pacote não possui serviços configurados.";
                break;
            }

            // 1. If recorrente, create in Recorrencias table
            $id_recorrencia_val = "NULL";
            if ($pacote['is_recorrente'] == 1) {
                $primeiro_servico_id = (int)$items[0]['id_servico'];
                $valor_rec = (float)$pacote['valor_total'];
                $intervalo = (int)$pacote['intervalo_dias_recorrencia'];
                $data_inicio = date('Y-m-d');
                $obs_rec = mysqli_real_escape_string($link, "Pacote: " . $pacote['nome_pacote']);

                $qRec = "INSERT INTO Recorrencias (id_cliente, id_servico, quantidade, valor_sugerido_recorrencia, tipo_periodo, intervalo, data_inicio_cobranca, observacoes) 
                         VALUES ($id_cliente, $primeiro_servico_id, 1, $valor_rec, 'dias', $intervalo, '$data_inicio', '$obs_rec')";
                if (DBExecute($link, $qRec)) {
                    $id_recorrencia_val = mysqli_insert_id($link);
                }
            }

            // 2. Insert into ClientePacotes com id_pet opcional
            $qCP = "INSERT INTO ClientePacotes (id_cliente, id_pacote, id_pet, id_recorrencia, status) 
                    VALUES ($id_cliente, $id_pacote, $id_pet_val, $id_recorrencia_val, 'ativo')";
            if (DBExecute($link, $qCP)) {
                $id_cliente_pacote = mysqli_insert_id($link);

                // 3. Populate ClientePacoteSaldos
                foreach ($items as $it) {
                    $id_srv = (int)$it['id_servico'];
                    $qtd = (int)$it['quantidade'];
                    DBExecute($link, "INSERT INTO ClientePacoteSaldos (id_cliente_pacote, id_servico, qtd_total, qtd_utilizada) 
                                      VALUES ($id_cliente_pacote, $id_srv, $qtd, 0)");
                }

                $response['success'] = true;
                $response['message'] = "Pacote vinculado ao cliente com sucesso! Saldos de serviços liberados.";
            } else {
                $response['message'] = "Erro ao vincular pacote: " . mysqli_error($link);
            }
            break;

        case 'get_pets_by_cliente':
            $id_cliente = (int) ($_REQUEST['id_cliente'] ?? 0);
            if ($id_cliente <= 0) {
                $response['message'] = "Cliente não informado.";
                break;
            }

            $resPets = DBExecute($link, "SELECT id_pet, nome, porte, tipo_pelagem FROM Pets WHERE id_cliente = $id_cliente ORDER BY nome ASC");
            $pets = [];
            if ($resPets) {
                while ($p = mysqli_fetch_assoc($resPets)) {
                    $pets[] = $p;
                }
            }

            $response['success'] = true;
            $response['pets'] = $pets;
            break;

        case 'get_cliente_pacotes_saldo':
            $id_cliente = (int) ($_REQUEST['id_cliente'] ?? 0);
            $id_servico = (int) ($_REQUEST['id_servico'] ?? 0);
            $id_pet = (int) ($_REQUEST['id_pet'] ?? 0);

            if ($id_cliente <= 0) {
                $response['message'] = "Cliente não informado.";
                break;
            }

            $whereServ = $id_servico > 0 ? "AND cps.id_servico = $id_servico" : "";
            $wherePet = $id_pet > 0 ? "AND (cp.id_pet IS NULL OR cp.id_pet = $id_pet)" : "";

            $query = "SELECT cps.*, cp.id_pacote, cp.id_pet as pet_vinculado, p.nome_pacote, s.nome_servico, s.duracao_minutos,
                      (cps.qtd_total - cps.qtd_utilizada) as saldo_restante
                      FROM ClientePacoteSaldos cps
                      JOIN ClientePacotes cp ON cps.id_cliente_pacote = cp.id_cliente_pacote
                      JOIN Pacotes p ON cp.id_pacote = p.id_pacote
                      JOIN Servicos s ON cps.id_servico = s.id_servico
                      WHERE cp.id_cliente = $id_cliente 
                        AND cp.status = 'ativo'
                        AND (cps.qtd_total - cps.qtd_utilizada) > 0
                        $whereServ
                        $wherePet
                      ORDER BY cp.data_aquisicao ASC";

            $res = DBExecute($link, $query);
            $saldos = [];
            if ($res) {
                while ($r = mysqli_fetch_assoc($res)) {
                    $saldos[] = $r;
                }
            }

            $response['success'] = true;
            $response['saldos'] = $saldos;
            break;

        case 'get_extrato_pacote':
            $id_cliente_pacote = (int) ($_REQUEST['id_cliente_pacote'] ?? 0);
            if ($id_cliente_pacote <= 0) {
                $response['message'] = "ID do contrato de pacote não informado.";
                break;
            }

            // Pacote info
            $qP = "SELECT cp.*, p.nome_pacote, p.valor_total, p.is_recorrente, p.intervalo_dias_recorrencia, p.icone,
                          c.nome as nome_tutor, c.telefone as telefone_tutor, c.email as email_tutor,
                          pt.nome as nome_pet_exclusivo,
                          DATE_FORMAT(cp.data_aquisicao, '%d/%m/%Y %H:%i') as data_aquisicao_fmt
                   FROM ClientePacotes cp
                   JOIN Pacotes p ON cp.id_pacote = p.id_pacote
                   JOIN Clientes c ON cp.id_cliente = c.id_cliente
                   LEFT JOIN Pets pt ON cp.id_pet = pt.id_pet
                   WHERE cp.id_cliente_pacote = $id_cliente_pacote";
            $resP = DBExecute($link, $qP);
            if (!$resP || mysqli_num_rows($resP) == 0) {
                $response['message'] = "Contrato de pacote não localizado.";
                break;
            }
            $pacote = mysqli_fetch_assoc($resP);

            // Saldos
            $qSaldos = "SELECT cps.*, s.nome_servico, s.duracao_minutos, s.icone_servico,
                               (cps.qtd_total - cps.qtd_utilizada) as saldo_restante
                        FROM ClientePacoteSaldos cps
                        JOIN Servicos s ON cps.id_servico = s.id_servico
                        WHERE cps.id_cliente_pacote = $id_cliente_pacote";
            $resS = DBExecute($link, $qSaldos);
            $saldos = [];
            if ($resS) {
                while ($s = mysqli_fetch_assoc($resS)) {
                    $saldos[] = $s;
                }
            }

            // Histórico de Utilizações
            $qCons = "SELECT cpc.*, s.nome_servico, pt.nome as nome_pet,
                             DATE_FORMAT(cpc.data_consumo, '%d/%m/%Y %H:%i') as data_consumo_fmt
                      FROM ClientePacoteConsumo cpc
                      JOIN Servicos s ON cpc.id_servico = s.id_servico
                      JOIN Pets pt ON cpc.id_pet = pt.id_pet
                      WHERE cpc.id_cliente_pacote = $id_cliente_pacote
                      ORDER BY cpc.data_consumo DESC";
            $resC = DBExecute($link, $qCons);
            $consumos = [];
            if ($resC) {
                while ($c = mysqli_fetch_assoc($resC)) {
                    $consumos[] = $c;
                }
            }

            $response['success'] = true;
            $response['pacote'] = $pacote;
            $response['saldos'] = $saldos;
            $response['consumos'] = $consumos;
            break;

        case 'consumir_pacote_servico':
            $id_cliente_pacote = (int) ($_POST['id_cliente_pacote'] ?? 0);
            $id_servico = (int) ($_POST['id_servico'] ?? 0);
            $id_pet = (int) ($_POST['id_pet'] ?? 0);
            $id_agendamento = !empty($_POST['id_agendamento']) ? (int)$_POST['id_agendamento'] : "NULL";
            $observacao = mysqli_real_escape_string($link, $_POST['observacao'] ?? 'Consumo pelo Banho e Tosa');

            if ($id_cliente_pacote <= 0 || $id_servico <= 0 || $id_pet <= 0) {
                $response['message'] = "Dados de consumo incompletos.";
                break;
            }

            // Check saldo
            $qCheck = "SELECT id_saldo, qtd_total, qtd_utilizada 
                       FROM ClientePacoteSaldos 
                       WHERE id_cliente_pacote = $id_cliente_pacote AND id_servico = $id_servico";
            $resCheck = DBExecute($link, $qCheck);
            if ($resCheck && $saldo = mysqli_fetch_assoc($resCheck)) {
                if ($saldo['qtd_utilizada'] >= $saldo['qtd_total']) {
                    $response['message'] = "Saldo deste serviço no pacote já está esgotado.";
                    break;
                }

                // Increment qtd_utilizada
                $newUtil = $saldo['qtd_utilizada'] + 1;
                $id_saldo = (int)$saldo['id_saldo'];
                DBExecute($link, "UPDATE ClientePacoteSaldos SET qtd_utilizada = $newUtil WHERE id_saldo = $id_saldo");

                // Log consumo
                DBExecute($link, "INSERT INTO ClientePacoteConsumo (id_cliente_pacote, id_servico, id_pet, id_agendamento, observacao) 
                                  VALUES ($id_cliente_pacote, $id_servico, $id_pet, $id_agendamento, '$observacao')");

                // Check if all items in package are finished
                $qAll = "SELECT COUNT(*) as total_itens, 
                         SUM(CASE WHEN qtd_utilizada >= qtd_total THEN 1 ELSE 0 END) as itens_esgotados
                         FROM ClientePacoteSaldos WHERE id_cliente_pacote = $id_cliente_pacote";
                $resAll = DBExecute($link, $qAll);
                if ($resAll && $rAll = mysqli_fetch_assoc($resAll)) {
                    if ($rAll['total_itens'] == $rAll['itens_esgotados']) {
                        DBExecute($link, "UPDATE ClientePacotes SET status = 'esgotado' WHERE id_cliente_pacote = $id_cliente_pacote");
                    }
                }

                $response['success'] = true;
                $response['message'] = "Crédito do pacote consumido com sucesso!";
            } else {
                $response['message'] = "Saldo não localizado para este pacote e serviço.";
            }
            break;

        case 'get_banho_producao_fila':
            if (!AppHelper::isVetMode()) {
                $response['message'] = "Acesso exclusivo ao Modo Vet.";
                break;
            }

            // 0. Verificar se Gmail está configurado para envio de e-mails
            $resCfgE = DBExecute($link, "SELECT google_oauth_token, google_oauth_email FROM ConfiguracoesEmissor LIMIT 1");
            $gmailConfigurado = false;
            if ($resCfgE && $rowCfgE = mysqli_fetch_assoc($resCfgE)) {
                $gmailConfigurado = !empty($rowCfgE['google_oauth_token']) || !empty($rowCfgE['google_oauth_email']);
            }

            // 1. AUTO-SYNC: Apenas banhos agendados para HOJE entram automaticamente na coluna de espera da esteira
            $qAutoSync = "INSERT INTO BanhoProducaoFila (id_agendamento, id_pet, id_colaborador, etapa, horario_entrada, observacoes_estetica)
                          SELECT a.id_agendamento, a.id_pet, a.id_vet, 'aguardando', a.data_inicio, a.descricao
                          FROM Agendamentos a
                          WHERE a.tipo_agenda = 'banho_tosa'
                            AND a.status NOT IN ('Cancelado', 'Concluído')
                            AND DATE(a.data_inicio) = CURDATE()
                            AND a.id_pet IS NOT NULL
                            AND NOT EXISTS (
                              SELECT 1 FROM BanhoProducaoFila f WHERE f.id_agendamento = a.id_agendamento
                            )";
            DBExecute($link, $qAutoSync);

            // 2. Buscar esteira: exibe apenas os do dia em "aguardando" (ou qualquer pet que já tenha iniciado o atendimento)
            $query = "SELECT f.*, 
                             COALESCE(NULLIF(f.observacoes_estetica, ''), a.descricao, '') as observacoes_estetica,
                             COALESCE(NULLIF(a.descricao, ''), f.observacoes_estetica, '') as observacoes_agendamento,
                             p.nome as nome_pet, p.porte, p.tipo_pelagem, p.preferencias_banho,
                             c.id_cliente, c.nome as nome_tutor, c.telefone as telefone_tutor, c.email as email_tutor,
                             v.nome as nome_colaborador,
                             s.nome_servico, s.duracao_minutos,
                             pac.nome_pacote,
                             a.status as status_agendamento,
                             CASE 
                               WHEN a.id_agendamento IS NULL OR (a.data_inicio IS NOT NULL AND a.titulo LIKE 'Banho/Tosa: %') THEN 1 
                               ELSE 0 
                             END as is_avulso,
                             DATE_FORMAT(f.horario_entrada, '%H:%i') as horario_entrada_fmt,
                             (SELECT COUNT(*) FROM BanhoCheckinFotos bcf WHERE bcf.id_fila = f.id_fila) as total_fotos
                      FROM BanhoProducaoFila f
                      JOIN Pets p ON f.id_pet = p.id_pet
                      JOIN Clientes c ON p.id_cliente = c.id_cliente
                      LEFT JOIN Agendamentos a ON f.id_agendamento = a.id_agendamento
                      LEFT JOIN Servicos s ON a.id_servico = s.id_servico
                      LEFT JOIN ClientePacotes cp ON a.id_cliente_pacote = cp.id_cliente_pacote
                      LEFT JOIN Pacotes pac ON cp.id_pacote = pac.id_pacote
                      LEFT JOIN Veterinarios v ON f.id_colaborador = v.id_vet
                      WHERE f.etapa != 'finalizado'
                        AND (
                          f.etapa != 'aguardando'
                          OR DATE(f.horario_entrada) = CURDATE()
                          OR (a.data_inicio IS NOT NULL AND DATE(a.data_inicio) = CURDATE())
                        )
                      ORDER BY f.horario_entrada ASC";

            $res = DBExecute($link, $query);
            $fila = [];
            if ($res) {
                while ($r = mysqli_fetch_assoc($res)) {
                    $fila[] = $r;
                }
            }

            $response['success'] = true;
            $response['gmail_configurado'] = $gmailConfigurado;
            $response['fila'] = $fila;
            break;

        case 'criar_checkin_banho':
            if (!AppHelper::isVetMode()) {
                $response['message'] = "Acesso exclusivo ao Modo Vet.";
                break;
            }

            $id_pet = (int) ($_POST['id_pet'] ?? 0);
            $id_servico = (int) ($_POST['id_servico'] ?? 0);
            $id_colaborador = !empty($_POST['id_colaborador']) ? (int)$_POST['id_colaborador'] : null;
            $id_colaborador_sql = $id_colaborador ? $id_colaborador : "NULL";
            $obsRaw = trim($_POST['observacoes_estetica'] ?? ($_POST['observacoes'] ?? ($_POST['descricao'] ?? '')));
            $observacoes = mysqli_real_escape_string($link, $obsRaw);
            $usar_saldo = isset($_POST['usar_saldo_pacote']) && $_POST['usar_saldo_pacote'] == 1;

            if ($id_pet <= 0) {
                $response['message'] = "Selecione o pet para dar entrada.";
                break;
            }

            // Buscar dados do pet e tutor
            $qPetInfo = "SELECT p.*, c.id_cliente, c.nome as nome_tutor, c.telefone as telefone_tutor, c.email as email_tutor 
                         FROM Pets p 
                         JOIN Clientes c ON p.id_cliente = c.id_cliente 
                         WHERE p.id_pet = $id_pet";
            $resPetInfo = DBExecute($link, $qPetInfo);
            if (!$resPetInfo || mysqli_num_rows($resPetInfo) == 0) {
                $response['message'] = "Pet não encontrado.";
                break;
            }
            $petInfo = mysqli_fetch_assoc($resPetInfo);
            $id_cliente = (int)$petInfo['id_cliente'];

            // Obter serviço padrão se não informado
            if ($id_servico <= 0) {
                $qDefServ = "SELECT id_servico, nome_servico, duracao_minutos FROM Servicos WHERE disponivel_banho = 1 ORDER BY id_servico ASC LIMIT 1";
                $rDefServ = DBExecute($link, $qDefServ);
                if ($rDefServ && $rowDef = mysqli_fetch_assoc($rDefServ)) {
                    $id_servico = (int)$rowDef['id_servico'];
                    $nomeServico = $rowDef['nome_servico'];
                    $duracaoBase = (int)$rowDef['duracao_minutos'];
                } else {
                    $nomeServico = 'Banho & Tosa';
                    $duracaoBase = 30;
                }
            } else {
                $rServ = DBExecute($link, "SELECT nome_servico, duracao_minutos FROM Servicos WHERE id_servico = $id_servico");
                $rowS = mysqli_fetch_assoc($rServ);
                $nomeServico = $rowS['nome_servico'] ?? 'Banho & Tosa';
                $duracaoBase = (int)($rowS['duracao_minutos'] ?? 30);
            }

            // Cálculo da duração inteligente
            $porte = $petInfo['porte'] ?: 'P';
            $pelagem = $petInfo['tipo_pelagem'] ?: 'Curto';
            $mult = 1.0;
            if ($porte === 'M') $mult = 1.2;
            if ($porte === 'G') $mult = 1.5;
            if ($porte === 'GG') $mult = 2.0;

            $duracaoFinal = (int) round($duracaoBase * $mult);
            if ($pelagem === 'Longo' || $pelagem === 'Dupla Pelagem') {
                $duracaoFinal += 15;
            }

            $dtInicioStr = $_POST['data_inicio'] ?? '';
            if (!empty($dtInicioStr)) {
                $dtInicio = new DateTime($dtInicioStr, new DateTimeZone('America/Sao_Paulo'));
            } else {
                $dtInicio = new DateTime('now', new DateTimeZone('America/Sao_Paulo'));
            }
            $dtFim = clone $dtInicio;
            $dtFim->modify("+{$duracaoFinal} minutes");
            $startStr = $dtInicio->format('Y-m-d H:i:s');
            $endStr = $dtFim->format('Y-m-d H:i:s');
            $statusAgend = 'Agendado';

            // 1. Verificar e abater saldo de pacote do tutor
            $id_cliente_pacote_val = "NULL";
            if ($usar_saldo && $id_servico > 0) {
                $qPac = "SELECT cp.id_cliente_pacote, cps.id_saldo, cps.qtd_total, cps.qtd_utilizada 
                         FROM ClientePacotes cp 
                         JOIN ClientePacoteSaldos cps ON cp.id_cliente_pacote = cps.id_cliente_pacote 
                         WHERE cp.id_cliente = $id_cliente 
                           AND cp.status = 'ativo' 
                           AND cps.id_servico = $id_servico 
                           AND (cps.qtd_total - cps.qtd_utilizada) > 0 
                         ORDER BY cp.data_aquisicao ASC LIMIT 1";
                $rPac = DBExecute($link, $qPac);
                if ($rPac && $pacRow = mysqli_fetch_assoc($rPac)) {
                    $id_cliente_pacote_val = (int)$pacRow['id_cliente_pacote'];
                    $newUtil = $pacRow['qtd_utilizada'] + 1;
                    $idSaldo = (int)$pacRow['id_saldo'];
                    DBExecute($link, "UPDATE ClientePacoteSaldos SET qtd_utilizada = $newUtil WHERE id_saldo = $idSaldo");
                }
            }

            // 2. CRIAR O ITEM AUTOMATICAMENTE NA AGENDA
            $titulo = mysqli_real_escape_string($link, "Banho/Tosa: " . $petInfo['nome'] . " (" . $nomeServico . ")");
            $queryAgend = "INSERT INTO Agendamentos (id_cliente, id_pet, id_vet, id_servico, id_cliente_pacote, tipo_agenda, titulo, descricao, data_inicio, data_fim, status) 
                           VALUES ($id_cliente, $id_pet, $id_colaborador_sql, $id_servico, $id_cliente_pacote_val, 'banho_tosa', '$titulo', '$observacoes', '$startStr', '$endStr', '$statusAgend')";
            
            $id_agendamento_val = "NULL";
            if (DBExecute($link, $queryAgend)) {
                $id_agendamento_val = mysqli_insert_id($link);

                // Log de consumo se utilizou pacote
                if ($id_cliente_pacote_val !== "NULL") {
                    DBExecute($link, "INSERT INTO ClientePacoteConsumo (id_cliente_pacote, id_servico, id_pet, id_agendamento, observacao) 
                                      VALUES ($id_cliente_pacote_val, $id_servico, $id_pet, $id_agendamento_val, 'Check-in na Esteira')");
                }
            }

            // 3. INSERIR NA ESTEIRA DE PRODUÇÃO VINCULADO AO AGENDAMENTO
            $queryFila = "INSERT INTO BanhoProducaoFila (id_agendamento, id_pet, id_colaborador, etapa, horario_entrada, observacoes_estetica) 
                          VALUES ($id_agendamento_val, $id_pet, $id_colaborador_sql, 'aguardando', '$startStr', '$observacoes')";

            if (DBExecute($link, $queryFila)) {
                $id_fila = mysqli_insert_id($link);

                // Upload das fotos de check-in
                if (isset($_FILES['fotos_checkin']) && !empty($_FILES['fotos_checkin']['name'][0])) {
                    $uploadDir = __DIR__ . '/uploads/banho_fotos/';
                    if (!is_dir($uploadDir)) {
                        mkdir($uploadDir, 0755, true);
                    }

                    $totalFiles = count($_FILES['fotos_checkin']['name']);
                    for ($i = 0; $i < $totalFiles; $i++) {
                        if ($_FILES['fotos_checkin']['error'][$i] === UPLOAD_ERR_OK) {
                            $tmpName = $_FILES['fotos_checkin']['tmp_name'][$i];
                            $origName = $_FILES['fotos_checkin']['name'][$i];
                            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

                            if (in_array($ext, ['jpg', 'jpeg', 'jfif', 'png', 'webp'])) {
                                $bucketUrl = StorageMigrationHelper::getBucketUrl($link);
                                $cloudOk = false;
                                if (!empty($bucketUrl)) {
                                    $cloudKey = 'banho_fotos/checkin_' . $id_fila . '_' . time() . '_' . $i . '.' . $ext;
                                    $upRes = StorageMigrationHelper::uploadToOracle($bucketUrl, $cloudKey, $tmpName);
                                    if ($upRes['success']) {
                                        $relPath = $upRes['public_url'];
                                        $relPathSafe = mysqli_real_escape_string($link, $relPath);
                                        DBExecute($link, "INSERT INTO BanhoCheckinFotos (id_fila, id_pet, foto_url) VALUES ($id_fila, $id_pet, '$relPathSafe')");
                                        $cloudOk = true;
                                    }
                                }

                                if (!$cloudOk) {
                                    $newFileName = 'checkin_' . $id_fila . '_' . time() . '_' . $i . '.' . $ext;
                                    $destPath = $uploadDir . $newFileName;
                                    if (move_uploaded_file($tmpName, $destPath)) {
                                        $relPath = 'uploads/banho_fotos/' . $newFileName;
                                        DBExecute($link, "INSERT INTO BanhoCheckinFotos (id_fila, id_pet, foto_url) VALUES ($id_fila, $id_pet, '$relPath')");
                                    }
                                }
                            }
                        }
                    }
                }

                $response['success'] = true;
                $response['message'] = "Check-in realizado com sucesso! Pet inserido na esteira e agendamento gerado.";
            } else {
                $response['message'] = "Erro ao dar entrada na fila: " . mysqli_error($link);
            }
            break;

        case 'update_etapa_banho':
            if (!AppHelper::isVetMode()) {
                $response['message'] = "Acesso exclusivo ao Modo Vet.";
                break;
            }

            $id_fila = (int) ($_POST['id_fila'] ?? 0);
            $nova_etapa = mysqli_real_escape_string($link, $_POST['nova_etapa'] ?? '');
            $etapas_validas = ['aguardando', 'em_banho', 'secagem', 'tosa_finalizacao', 'pronto', 'finalizado'];

            if ($id_fila <= 0 || !in_array($nova_etapa, $etapas_validas)) {
                $response['message'] = "Parâmetros inválidos para alteração de etapa.";
                break;
            }

            // Buscar dados atuais da fila
            $resF = DBExecute($link, "SELECT * FROM BanhoProducaoFila WHERE id_fila = $id_fila");
            if (!$resF || mysqli_num_rows($resF) == 0) {
                $response['message'] = "Registro da fila não encontrado.";
                break;
            }
            $filaItem = mysqli_fetch_assoc($resF);
            $id_agendamento = (int)($filaItem['id_agendamento'] ?? 0);

            $saida_sql = ($nova_etapa === 'finalizado') ? ", horario_saida = NOW()" : "";
            $query = "UPDATE BanhoProducaoFila SET etapa = '$nova_etapa' $saida_sql WHERE id_fila = $id_fila";

            if (DBExecute($link, $query)) {
                // Sincronizar status do Agendamento vinculado
                if ($id_agendamento > 0) {
                    if (in_array($nova_etapa, ['em_banho', 'secagem', 'tosa_finalizacao'])) {
                        DBExecute($link, "UPDATE Agendamentos SET status = 'Em Andamento' WHERE id_agendamento = $id_agendamento");
                    } elseif ($nova_etapa === 'pronto') {
                        DBExecute($link, "UPDATE Agendamentos SET status = 'Realizado' WHERE id_agendamento = $id_agendamento");
                    } elseif ($nova_etapa === 'finalizado') {
                        DBExecute($link, "UPDATE Agendamentos SET status = 'Concluído' WHERE id_agendamento = $id_agendamento");
                    }
                }

                $response['success'] = true;
                $response['message'] = "Etapa atualizada com sucesso!";
            } else {
                $response['message'] = "Erro ao atualizar etapa: " . mysqli_error($link);
            }
            break;

        case 'editar_checkin_banho':
            if (!AppHelper::isVetMode()) {
                $response['message'] = "Acesso exclusivo ao Modo Vet.";
                break;
            }

            $id_fila = (int) ($_POST['id_fila'] ?? 0);
            $id_servico = (int) ($_POST['id_servico'] ?? 0);
            $id_colaborador = !empty($_POST['id_colaborador']) ? (int)$_POST['id_colaborador'] : null;
            $id_colaborador_sql = $id_colaborador ? $id_colaborador : "NULL";
            $observacoes = mysqli_real_escape_string($link, $_POST['observacoes_estetica'] ?? '');

            if ($id_fila <= 0) {
                $response['message'] = "ID da fila não informado.";
                break;
            }

            // Buscar registro atual
            $resF = DBExecute($link, "SELECT * FROM BanhoProducaoFila WHERE id_fila = $id_fila");
            if (!$resF || mysqli_num_rows($resF) == 0) {
                $response['message'] = "Registro não encontrado.";
                break;
            }
            $filaItem = mysqli_fetch_assoc($resF);
            $id_agendamento = (int)($filaItem['id_agendamento'] ?? 0);
            $id_pet = (int)$filaItem['id_pet'];

            // Atualizar BanhoProducaoFila
            DBExecute($link, "UPDATE BanhoProducaoFila SET id_colaborador = $id_colaborador_sql, observacoes_estetica = '$observacoes' WHERE id_fila = $id_fila");

            // Atualizar Agendamento vinculado
            if ($id_agendamento > 0) {
                $updServ = $id_servico > 0 ? "id_servico = $id_servico," : "";
                DBExecute($link, "UPDATE Agendamentos SET $updServ id_vet = $id_colaborador_sql, descricao = '$observacoes' WHERE id_agendamento = $id_agendamento");
            }

            // Upload de novas fotos se enviadas
            if (isset($_FILES['fotos_checkin']) && !empty($_FILES['fotos_checkin']['name'][0])) {
                $uploadDir = __DIR__ . '/uploads/banho_fotos/';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }

                $totalFiles = count($_FILES['fotos_checkin']['name']);
                for ($i = 0; $i < $totalFiles; $i++) {
                    if ($_FILES['fotos_checkin']['error'][$i] === UPLOAD_ERR_OK) {
                        $tmpName = $_FILES['fotos_checkin']['tmp_name'][$i];
                        $origName = $_FILES['fotos_checkin']['name'][$i];
                        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

                        if (in_array($ext, ['jpg', 'jpeg', 'jfif', 'png', 'webp'])) {
                            $bucketUrl = StorageMigrationHelper::getBucketUrl($link);
                            $cloudOk = false;
                            if (!empty($bucketUrl)) {
                                $cloudKey = 'banho_fotos/checkin_' . $id_fila . '_' . time() . '_' . $i . '.' . $ext;
                                $upRes = StorageMigrationHelper::uploadToOracle($bucketUrl, $cloudKey, $tmpName);
                                if ($upRes['success']) {
                                    $relPath = $upRes['public_url'];
                                    $relPathSafe = mysqli_real_escape_string($link, $relPath);
                                    DBExecute($link, "INSERT INTO BanhoCheckinFotos (id_fila, id_pet, foto_url) VALUES ($id_fila, $id_pet, '$relPathSafe')");
                                    $cloudOk = true;
                                }
                            }

                            if (!$cloudOk) {
                                $newFileName = 'checkin_' . $id_fila . '_' . time() . '_' . $i . '.' . $ext;
                                $destPath = $uploadDir . $newFileName;
                                if (move_uploaded_file($tmpName, $destPath)) {
                                    $relPath = 'uploads/banho_fotos/' . $newFileName;
                                    DBExecute($link, "INSERT INTO BanhoCheckinFotos (id_fila, id_pet, foto_url) VALUES ($id_fila, $id_pet, '$relPath')");
                                }
                            }
                        }
                    }
                }
            }

            $response['success'] = true;
            $response['message'] = "Registro de banho atualizado com sucesso!";
            break;

        case 'excluir_checkin_banho':
            if (!AppHelper::isVetMode()) {
                $response['message'] = "Acesso exclusivo ao Modo Vet.";
                break;
            }

            $id_fila = (int) ($_POST['id_fila'] ?? 0);
            if ($id_fila <= 0) {
                $response['message'] = "ID da fila não informado.";
                break;
            }

            $resF = DBExecute($link, "SELECT * FROM BanhoProducaoFila WHERE id_fila = $id_fila");
            if (!$resF || mysqli_num_rows($resF) == 0) {
                $response['message'] = "Registro não encontrado.";
                break;
            }
            $filaItem = mysqli_fetch_assoc($resF);
            $id_agendamento = (int)($filaItem['id_agendamento'] ?? 0);

            // 1. Se consumiu crédito de pacote, devolver o crédito
            if ($id_agendamento > 0) {
                $resCons = DBExecute($link, "SELECT * FROM ClientePacoteConsumo WHERE id_agendamento = $id_agendamento");
                if ($resCons && $cons = mysqli_fetch_assoc($resCons)) {
                    $id_cp = (int)$cons['id_cliente_pacote'];
                    $id_srv = (int)$cons['id_servico'];
                    // Restituir saldo
                    DBExecute($link, "UPDATE ClientePacoteSaldos SET qtd_utilizada = GREATEST(0, qtd_utilizada - 1) WHERE id_cliente_pacote = $id_cp AND id_servico = $id_srv");
                    // Reativar pacote se estava esgotado
                    DBExecute($link, "UPDATE ClientePacotes SET status = 'ativo' WHERE id_cliente_pacote = $id_cp");
                    // Deletar log de consumo
                    DBExecute($link, "DELETE FROM ClientePacoteConsumo WHERE id_agendamento = $id_agendamento");
                }

                // Deletar o agendamento
                DBExecute($link, "DELETE FROM Agendamentos WHERE id_agendamento = $id_agendamento");
            }

            // 2. Deletar fotos associadas
            $resFotos = DBExecute($link, "SELECT foto_url FROM BanhoCheckinFotos WHERE id_fila = $id_fila");
            if ($resFotos) {
                while ($fot = mysqli_fetch_assoc($resFotos)) {
                    $filePath = __DIR__ . '/' . $fot['foto_url'];
                    if (file_exists($filePath)) {
                        @unlink($filePath);
                    }
                }
            }
            DBExecute($link, "DELETE FROM BanhoCheckinFotos WHERE id_fila = $id_fila");

            // 3. Deletar da Fila
            DBExecute($link, "DELETE FROM BanhoProducaoFila WHERE id_fila = $id_fila");

            $response['success'] = true;
            $response['message'] = "Pet removido da esteira e saldo restituído com sucesso!";
            break;

        case 'get_fotos_banho_checkin':
            $id_fila = (int) ($_REQUEST['id_fila'] ?? 0);
            if ($id_fila <= 0) {
                $response['message'] = "ID da fila não informado.";
                break;
            }

            $res = DBExecute($link, "SELECT * FROM BanhoCheckinFotos WHERE id_fila = $id_fila ORDER BY id_foto ASC");
            $fotos = [];
            if ($res) {
                while ($f = mysqli_fetch_assoc($res)) {
                    $fotos[] = $f;
                }
            }

            $response['success'] = true;
            $response['fotos'] = $fotos;
            break;

        case 'notificar_tutor_pronto_email':
            if (!AppHelper::isVetMode()) {
                $response['message'] = "Acesso exclusivo ao Modo Vet.";
                break;
            }

            $id_fila = (int) ($_POST['id_fila'] ?? 0);
            if ($id_fila <= 0) {
                $response['message'] = "ID da esteira inválido.";
                break;
            }

            $qFila = "SELECT f.*, p.nome as nome_pet, c.nome as nome_tutor, c.email as email_tutor 
                      FROM BanhoProducaoFila f
                      JOIN Pets p ON f.id_pet = p.id_pet
                      JOIN Clientes c ON p.id_cliente = c.id_cliente
                      WHERE f.id_fila = $id_fila";
            $resF = DBExecute($link, $qFila);
            if (!$resF || mysqli_num_rows($resF) == 0) {
                $response['message'] = "Registro não encontrado.";
                break;
            }

            $filaData = mysqli_fetch_assoc($resF);
            if (empty($filaData['email_tutor'])) {
                $response['message'] = "O tutor não possui e-mail cadastrado.";
                break;
            }

            // Fetch Emissor Name
            $empresa = "Clínica & Estética DinoVet";
            $resEmp = DBExecute($link, "SELECT nome_fantasia, razao_social FROM ConfiguracoesEmissor WHERE id_config = 1");
            if ($resEmp && $cfg = mysqli_fetch_assoc($resEmp)) {
                $empresa = $cfg['nome_fantasia'] ?: ($cfg['razao_social'] ?: $empresa);
            }

            require_once __DIR__ . '/helpers/GmailHelper.php';

            $subject = "🐾 Seu pet " . $filaData['nome_pet'] . " já está pronto e cheiroso!";
            $htmlBody = '
            <div style="font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 16px; overflow: hidden; padding: 30px; box-shadow: 0 4px 6px rgba(0,0,0,0.05);">
                <div style="text-align: center; margin-bottom: 25px;">
                    <div style="display: inline-block; background: #ccfbf1; color: #0d9488; font-size: 32px; padding: 15px; border-radius: 50%;">🐾</div>
                    <h2 style="color: #0f172a; margin: 15px 0 5px 0; font-size: 24px;">' . htmlspecialchars($filaData['nome_pet']) . ' está pronto!</h2>
                    <p style="color: #64748b; font-size: 14px; margin: 0;">' . htmlspecialchars($empresa) . '</p>
                </div>

                <p style="color: #334155; font-size: 15px; line-height: 1.6;">
                    Olá, <strong>' . htmlspecialchars($filaData['nome_tutor']) . '</strong>!
                </p>
                <p style="color: #334155; font-size: 15px; line-height: 1.6;">
                    Temos ótimas notícias! O atendimento de banho e estética do seu pet <strong>' . htmlspecialchars($filaData['nome_pet']) . '</strong> foi finalizado com muito carinho pela nossa equipe. Ele já está limpinho, cheiroso e pronto para ir para casa!
                </p>

                <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 15px; margin: 25px 0; text-align: center;">
                    <p style="color: #0d9488; font-weight: bold; margin: 0; font-size: 16px;">📍 Você já pode vir buscá-lo na nossa recepção.</p>
                </div>

                <p style="color: #94a3b8; font-size: 12px; text-align: center; margin-top: 30px; border-top: 1px solid #f1f5f9; padding-top: 15px;">
                    Atendimento prestado por ' . htmlspecialchars($empresa) . '. Agradecemos a confiança!
                </p>
            </div>';

            try {
                GmailHelper::sendEmail($filaData['email_tutor'], $subject, $htmlBody);
                $response['success'] = true;
                $response['message'] = "E-mail de notificação enviado com sucesso para " . htmlspecialchars($filaData['email_tutor']) . "!";
            } catch (Exception $e) {
                $response['message'] = "Falha ao enviar e-mail: " . $e->getMessage();
            }
            break;

        case 'get_horarios_disponiveis_banho':
            $data = mysqli_real_escape_string($link, $_REQUEST['data'] ?? date('Y-m-d'));
            $id_servico = (int) ($_REQUEST['id_servico'] ?? 0);
            $id_pet = (int) ($_REQUEST['id_pet'] ?? 0);

            if (empty($data)) {
                $response['message'] = "Data não informada.";
                break;
            }

            // 1. Duração base do serviço
            $duracao_base = 40;
            if ($id_servico > 0) {
                $resS = DBExecute($link, "SELECT duracao_minutos FROM Servicos WHERE id_servico = $id_servico");
                if ($resS && $s = mysqli_fetch_assoc($resS)) {
                    $duracao_base = (int)$s['duracao_minutos'] ?: 40;
                }
            }

            // 2. Multiplicador de porte e pelagem do pet
            $multiplicador = 1.0;
            if ($id_pet > 0) {
                $resP = DBExecute($link, "SELECT porte, tipo_pelagem FROM Pets WHERE id_pet = $id_pet");
                if ($resP && $pet = mysqli_fetch_assoc($resP)) {
                    $porte = strtoupper($pet['porte'] ?? 'P');
                    if ($porte === 'M') $multiplicador = 1.2;
                    else if ($porte === 'G') $multiplicador = 1.5;
                    else if ($porte === 'GG') $multiplicador = 1.8;

                    $pelagem = strtolower($pet['tipo_pelagem'] ?? '');
                    if (strpos($pelagem, 'long') !== false || strpos($pelagem, 'dupl') !== false) {
                        $multiplicador += 0.2;
                    }
                }
            }

            $duracao_estimada = (int) ceil($duracao_base * $multiplicador);

            // 3. Capacidade de atendimento simultâneo por horário (Configurada nas preferências do módulo)
            $capacidade_simultanea = 2;
            $resCfg = DBExecute($link, "SELECT banho_capacidade_simultanea FROM ConfiguracoesEmissor WHERE id_config = 1");
            if ($resCfg && $cfgB = mysqli_fetch_assoc($resCfg)) {
                $cap = (int)($cfgB['banho_capacidade_simultanea'] ?? 0);
                if ($cap > 0) {
                    $capacidade_simultanea = $cap;
                }
            }

            // 4. Buscar agendamentos existentes no dia
            $qAgend = "SELECT data_inicio, data_fim 
                       FROM Agendamentos 
                       WHERE tipo_agenda = 'banho_tosa' 
                         AND status NOT IN ('Cancelado') 
                         AND DATE(data_inicio) = '$data'";
            $resAgend = DBExecute($link, $qAgend);
            $agendamentosDia = [];
            if ($resAgend) {
                while ($ag = mysqli_fetch_assoc($resAgend)) {
                    $agendamentosDia[] = [
                        'inicio' => strtotime($ag['data_inicio']),
                        'fim' => strtotime($ag['data_fim'] ?: date('Y-m-d H:i:s', strtotime($ag['data_inicio'] . ' + 45 minutes')))
                    ];
                }
            }

            // 5. Gerar grade de horários (08:00 às 17:30)
            $slots = [];
            $horariosGrade = [
                '08:00', '08:30', '09:00', '09:30', '10:00', '10:30', '11:00', '11:30',
                '13:00', '13:30', '14:00', '14:30', '15:00', '15:30', '16:00', '16:30', '17:00', '17:30'
            ];

            $agoraTimestamp = time();
            $isHoje = ($data === date('Y-m-d'));

            foreach ($horariosGrade as $hora) {
                $slotInicioTimestamp = strtotime("$data $hora:00");
                $slotFimTimestamp = $slotInicioTimestamp + ($duracao_estimada * 60);

                // Se for hoje e o horário já passou
                if ($isHoje && $slotInicioTimestamp <= $agoraTimestamp + (15 * 60)) {
                    $slots[] = [
                        'hora' => $hora,
                        'disponivel' => false,
                        'vagas' => 0,
                        'motivo' => 'Horário já passou'
                    ];
                    continue;
                }

                // Contar sobreposições de agendamentos
                $ocupados = 0;
                foreach ($agendamentosDia as $ag) {
                    // Se houver intersecção entre [slotInicio, slotFim) e [agInicio, agFim)
                    if ($slotInicioTimestamp < $ag['fim'] && $slotFimTimestamp > $ag['inicio']) {
                        $ocupados++;
                    }
                }

                $vagasRestantes = max(0, $capacidade_simultanea - $ocupados);
                $disponivel = $vagasRestantes > 0;

                $slots[] = [
                    'hora' => $hora,
                    'disponivel' => $disponivel,
                    'vagas' => $vagasRestantes,
                    'motivo' => $disponivel ? 'Disponível' : 'Lotado'
                ];
            }

            $response['success'] = true;
            $response['data'] = $data;
            $response['duracao_estimada'] = $duracao_estimada;
            $response['slots'] = $slots;
            break;

        // =========================================================================
        // MÓDULO FINANCEIRO: FORNECEDORES
        // =========================================================================
        case 'listar_fornecedores':
            $termo = trim($_POST['termo'] ?? $_GET['termo'] ?? '');
            $apenasAtivos = isset($_REQUEST['apenas_ativos']) ? (int)$_REQUEST['apenas_ativos'] : 1;

            $whereForn = [];
            if ($apenasAtivos) {
                $whereForn[] = "ativo = 1";
            }
            if (!empty($termo)) {
                $termoSafe = mysqli_real_escape_string($link, $termo);
                $whereForn[] = "(razao_social LIKE '%$termoSafe%' OR nome_fantasia LIKE '%$termoSafe%' OR cpf_cnpj LIKE '%$termoSafe%')";
            }
            $sqlWhereForn = !empty($whereForn) ? "WHERE " . implode(" AND ", $whereForn) : "";

            $queryForn = "SELECT * FROM Fornecedores $sqlWhereForn ORDER BY razao_social ASC";
            $resForn = @DBExecute($link, $queryForn);
            $fornecedores = [];
            if ($resForn) {
                while ($fRow = mysqli_fetch_assoc($resForn)) {
                    $fornecedores[] = $fRow;
                }
            }
            $response['success'] = true;
            $response['data'] = $fornecedores;
            break;

        case 'obter_fornecedor':
            $idForn = (int)($_POST['id_fornecedor'] ?? $_GET['id_fornecedor'] ?? 0);
            if ($idForn <= 0) {
                $response['message'] = "ID do fornecedor inválido.";
                break;
            }
            $resForn = @DBExecute($link, "SELECT * FROM Fornecedores WHERE id_fornecedor = $idForn LIMIT 1");
            if ($resForn && $fRow = mysqli_fetch_assoc($resForn)) {
                $response['success'] = true;
                $response['data'] = $fRow;
            } else {
                $response['message'] = "Fornecedor não encontrado.";
            }
            break;

        case 'salvar_fornecedor':
            $idForn = (int)($_POST['id_fornecedor'] ?? 0);
            $razaoSocial = trim($_POST['razao_social'] ?? '');
            $nomeFantasia = trim($_POST['nome_fantasia'] ?? '');
            $cpfCnpjRaw = trim($_POST['cpf_cnpj'] ?? '');
            $cpfCnpjLimpo = preg_replace('/\D/', '', $cpfCnpjRaw);
            $telefone = trim($_POST['telefone'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $contatoResp = trim($_POST['contato_responsavel'] ?? '');
            $obs = trim($_POST['observacoes'] ?? '');

            if (empty($razaoSocial)) {
                $response['message'] = "A Razão Social ou Nome do fornecedor é obrigatório.";
                break;
            }

            $razaoSafe = mysqli_real_escape_string($link, $razaoSocial);
            $fantasiaSafe = mysqli_real_escape_string($link, $nomeFantasia);
            $docSafe = mysqli_real_escape_string($link, $cpfCnpjLimpo);
            $telSafe = mysqli_real_escape_string($link, $telefone);
            $emailSafe = mysqli_real_escape_string($link, $email);
            $contatoSafe = mysqli_real_escape_string($link, $contatoResp);
            $obsSafe = mysqli_real_escape_string($link, $obs);

            if ($idForn > 0) {
                $queryUpd = "UPDATE Fornecedores SET 
                                razao_social = '$razaoSafe',
                                nome_fantasia = '$fantasiaSafe',
                                cpf_cnpj = '$docSafe',
                                telefone = '$telSafe',
                                email = '$emailSafe',
                                contato_responsavel = '$contatoSafe',
                                observacoes = '$obsSafe'
                             WHERE id_fornecedor = $idForn";
                if (@DBExecute($link, $queryUpd)) {
                    $response['success'] = true;
                    $response['message'] = "Fornecedor atualizado com sucesso!";
                    $response['id_fornecedor'] = $idForn;
                } else {
                    $response['message'] = "Erro ao atualizar fornecedor: " . mysqli_error($link);
                }
            } else {
                $queryIns = "INSERT INTO Fornecedores (razao_social, nome_fantasia, cpf_cnpj, telefone, email, contato_responsavel, observacoes)
                             VALUES ('$razaoSafe', '$fantasiaSafe', '$docSafe', '$telSafe', '$emailSafe', '$contatoSafe', '$obsSafe')";
                if (@DBExecute($link, $queryIns)) {
                    $response['success'] = true;
                    $response['message'] = "Fornecedor cadastrado com sucesso!";
                    $response['id_fornecedor'] = mysqli_insert_id($link);
                } else {
                    $response['message'] = "Erro ao cadastrar fornecedor: " . mysqli_error($link);
                }
            }
            break;

        case 'excluir_fornecedor':
            $idForn = (int)($_POST['id_fornecedor'] ?? 0);
            if ($idForn <= 0) {
                $response['message'] = "ID do fornecedor inválido.";
                break;
            }
            // Verificar se possui despesas vinculadas
            $chkDesp = @DBExecute($link, "SELECT COUNT(*) as total FROM Despesas WHERE id_fornecedor = $idForn");
            $hasDesp = false;
            if ($chkDesp && $rCD = mysqli_fetch_assoc($chkDesp)) {
                if ((int)$rCD['total'] > 0) {
                    $hasDesp = true;
                }
            }
            if ($hasDesp) {
                // Soft delete (inativação) para preservar integridade
                @DBExecute($link, "UPDATE Fornecedores SET ativo = 0 WHERE id_fornecedor = $idForn");
                $response['success'] = true;
                $response['message'] = "Fornecedor inativado (possui despesas associadas).";
            } else {
                if (@DBExecute($link, "DELETE FROM Fornecedores WHERE id_fornecedor = $idForn")) {
                    $response['success'] = true;
                    $response['message'] = "Fornecedor excluído com sucesso!";
                } else {
                    $response['message'] = "Erro ao excluir fornecedor: " . mysqli_error($link);
                }
            }
            break;

        // =========================================================================
        // MÓDULO FINANCEIRO: CENTROS DE CUSTO
        // =========================================================================
        case 'listar_centros_custo':
            $resCC = @DBExecute($link, "SELECT * FROM CentrosCusto WHERE ativo = 1 ORDER BY nome ASC");
            $centros = [];
            if ($resCC) {
                while ($ccRow = mysqli_fetch_assoc($resCC)) {
                    $centros[] = $ccRow;
                }
            }
            $response['success'] = true;
            $response['data'] = $centros;
            break;

        case 'salvar_centro_custo':
            $idCC = (int)($_POST['id_centro_custo'] ?? 0);
            $nomeCC = trim($_POST['nome'] ?? '');
            $descCC = trim($_POST['descricao'] ?? '');
            $corCC = trim($_POST['cor'] ?? '#0284c7');

            if (empty($nomeCC)) {
                $response['message'] = "O nome do centro de custo é obrigatório.";
                break;
            }

            $nomeCCSafe = mysqli_real_escape_string($link, $nomeCC);
            $descCCSafe = mysqli_real_escape_string($link, $descCC);
            $corCCSafe = mysqli_real_escape_string($link, $corCC);

            if ($idCC > 0) {
                $qUpdCC = "UPDATE CentrosCusto SET nome = '$nomeCCSafe', descricao = '$descCCSafe', cor = '$corCCSafe' WHERE id_centro_custo = $idCC";
                if (@DBExecute($link, $qUpdCC)) {
                    $response['success'] = true;
                    $response['message'] = "Centro de custo atualizado!";
                } else {
                    $response['message'] = "Erro ao atualizar centro de custo: " . mysqli_error($link);
                }
            } else {
                $qInsCC = "INSERT INTO CentrosCusto (nome, descricao, cor) VALUES ('$nomeCCSafe', '$descCCSafe', '$corCCSafe')";
                if (@DBExecute($link, $qInsCC)) {
                    $response['success'] = true;
                    $response['message'] = "Centro de custo criado!";
                    $response['id_centro_custo'] = mysqli_insert_id($link);
                } else {
                    $response['message'] = "Erro ao criar centro de custo: " . mysqli_error($link);
                }
            }
            break;

        case 'excluir_centro_custo':
            $idCC = (int)($_POST['id_centro_custo'] ?? 0);
            if ($idCC <= 0) {
                $response['message'] = "ID do centro de custo inválido.";
                break;
            }
            @DBExecute($link, "UPDATE CentrosCusto SET ativo = 0 WHERE id_centro_custo = $idCC");
            $response['success'] = true;
            $response['message'] = "Centro de custo removido com sucesso!";
            break;

        // =========================================================================
        // MÓDULO FINANCEIRO: DESPESAS (CONTAS A PAGAR)
        // =========================================================================
        case 'sincronizar_recorrencias_mes':
            $mesAlvo = trim($_POST['mes'] ?? $_GET['mes'] ?? date('Y-m'));
            if (!preg_match('/^\d{4}-\d{2}$/', $mesAlvo)) {
                $mesAlvo = date('Y-m');
            }

            // Buscar todas as matrizes recorrentes ativas
            $qRec = "SELECT * FROM Despesas WHERE tipo = 'recorrente' AND recorrencia_ativa = 1";
            $resRec = @DBExecute($link, $qRec);
            $geradas = 0;

            if ($resRec) {
                while ($matriz = mysqli_fetch_assoc($resRec)) {
                    $idMatriz = (int)$matriz['id_despesa'];

                    // Verificar se já existe despesa gerada para esse mês vinculado a esta matriz
                    $qCheck = "SELECT id_despesa FROM Despesas 
                               WHERE (id_despesa_pai = $idMatriz OR id_despesa = $idMatriz) 
                                 AND data_competencia = '$mesAlvo' 
                               LIMIT 1";
                    $resCheck = @DBExecute($link, $qCheck);
                    if ($resCheck && mysqli_num_rows($resCheck) > 0) {
                        // Já existe despesa para esta competência
                        continue;
                    }

                    // Determinar dia de vencimento
                    $diaVenc = (int)($matriz['dia_vencimento_recorrencia'] ?? 10);
                    if ($diaVenc <= 0 || $diaVenc > 31) $diaVenc = 10;

                    // Ajustar último dia do mês alvo se o mês tiver menos dias
                    $ultimoDiaMes = (int)date('t', strtotime($mesAlvo . '-01'));
                    $diaFinal = min($diaVenc, $ultimoDiaMes);
                    $dataVencimentoCalculada = $mesAlvo . '-' . str_pad($diaFinal, 2, '0', STR_PAD_LEFT);

                    $idFornSafe = (int)$matriz['id_fornecedor'];
                    $idCCSafe = !empty($matriz['id_centro_custo']) ? (int)$matriz['id_centro_custo'] : "NULL";
                    $descSafe = mysqli_real_escape_string($link, $matriz['descricao']);
                    $valorSafe = (float)$matriz['valor'];
                    $numDocSafe = mysqli_real_escape_string($link, $matriz['numero_documento'] ?? '');
                    $obsSafe = mysqli_real_escape_string($link, $matriz['observacoes'] ?? '');

                    $qInsNova = "INSERT INTO Despesas (
                                    id_fornecedor, id_centro_custo, descricao, tipo, status, 
                                    data_competencia, data_vencimento, valor, numero_documento, 
                                    observacoes, id_despesa_pai, parcela_atual, total_parcelas, recorrencia_ativa
                                 ) VALUES (
                                    $idFornSafe, $idCCSafe, '$descSafe', 'recorrente', 'Em Aberto',
                                    '$mesAlvo', '$dataVencimentoCalculada', $valorSafe, '$numDocSafe',
                                    '$obsSafe', $idMatriz, 1, 1, 0
                                 )";
                    if (@DBExecute($link, $qInsNova)) {
                        $geradas++;
                    }
                }
            }

            $response['success'] = true;
            $response['geradas_count'] = $geradas;
            $response['message'] = $geradas > 0 ? "Foram sincronizadas $geradas despesas recorrentes para o mês $mesAlvo." : "Todas as recorrências deste mês já estavam sincronizadas.";
            break;

        case 'listar_despesas':
            $mesFiltro = trim($_POST['mes'] ?? $_GET['mes'] ?? date('Y-m'));
            if (!preg_match('/^\d{4}-\d{2}$/', $mesFiltro)) {
                $mesFiltro = date('Y-m');
            }

            // Regra especial solicitada pelo usuário:
            // "o botão 'Sincronizar Recorrências' (ou a abertura do mês na tela) gera a despesa do mês automaticamente, 
            // exceto se o mês for no passado. Meses passados só geram a partir das recorrencias se for clicado o botão."
            $autoSync = !empty($_REQUEST['auto_sync']);
            $mesAtual = date('Y-m');
            if ($autoSync && ($mesFiltro >= $mesAtual)) {
                // Sincroniza automaticamente recorrências para o mês atual ou futuro se ainda faltar alguma
                $qRec = "SELECT * FROM Despesas WHERE tipo = 'recorrente' AND recorrencia_ativa = 1";
                $resRec = @DBExecute($link, $qRec);
                if ($resRec) {
                    while ($matriz = mysqli_fetch_assoc($resRec)) {
                        $idMatriz = (int)$matriz['id_despesa'];
                        $qCheck = "SELECT id_despesa FROM Despesas WHERE (id_despesa_pai = $idMatriz OR id_despesa = $idMatriz) AND data_competencia = '$mesFiltro' LIMIT 1";
                        $resCheck = @DBExecute($link, $qCheck);
                        if (!$resCheck || mysqli_num_rows($resCheck) === 0) {
                            $diaVenc = (int)($matriz['dia_vencimento_recorrencia'] ?? 10);
                            if ($diaVenc <= 0 || $diaVenc > 31) $diaVenc = 10;
                            $ultimoDiaMes = (int)date('t', strtotime($mesFiltro . '-01'));
                            $diaFinal = min($diaVenc, $ultimoDiaMes);
                            $dataVencCalculada = $mesFiltro . '-' . str_pad($diaFinal, 2, '0', STR_PAD_LEFT);

                            $idFornSafe = (int)$matriz['id_fornecedor'];
                            $idCCSafe = !empty($matriz['id_centro_custo']) ? (int)$matriz['id_centro_custo'] : "NULL";
                            $descSafe = mysqli_real_escape_string($link, $matriz['descricao']);
                            $valorSafe = (float)$matriz['valor'];
                            $numDocSafe = mysqli_real_escape_string($link, $matriz['numero_documento'] ?? '');
                            $obsSafe = mysqli_real_escape_string($link, $matriz['observacoes'] ?? '');

                            @DBExecute($link, "INSERT INTO Despesas (
                                id_fornecedor, id_centro_custo, descricao, tipo, status, 
                                data_competencia, data_vencimento, valor, numero_documento, 
                                observacoes, id_despesa_pai, parcela_atual, total_parcelas, recorrencia_ativa
                            ) VALUES (
                                $idFornSafe, $idCCSafe, '$descSafe', 'recorrente', 'Em Aberto',
                                '$mesFiltro', '$dataVencCalculada', $valorSafe, '$numDocSafe',
                                '$obsSafe', $idMatriz, 1, 1, 0
                            )");
                        }
                    }
                }
            }

            $idCCFiltro = (int)($_REQUEST['id_centro_custo'] ?? 0);
            $idFornFiltro = (int)($_REQUEST['id_fornecedor'] ?? 0);
            $statusFiltro = trim($_REQUEST['status'] ?? '');
            $buscaFiltro = trim($_REQUEST['busca'] ?? '');

            // Não trazer a matriz base pura de recorrência se ela não for uma instância executável
            // (a matriz base tem recorrencia_ativa = 1 e id_despesa_pai IS NULL, mas se data_competencia for diferente do mês, ignorar)
            $whereDesp = [
                "d.data_competencia = '$mesFiltro'",
                "(d.recorrencia_ativa = 0 OR d.data_competencia = '$mesFiltro')"
            ];

            if ($idCCFiltro > 0) {
                $whereDesp[] = "d.id_centro_custo = $idCCFiltro";
            }
            if ($idFornFiltro > 0) {
                $whereDesp[] = "d.id_fornecedor = $idFornFiltro";
            }
            if (!empty($statusFiltro) && in_array($statusFiltro, ['Em Aberto', 'Liquidada', 'Cancelada'])) {
                $whereDesp[] = "d.status = '$statusFiltro'";
            } elseif ($statusFiltro === 'Atrasada') {
                $whereDesp[] = "d.status = 'Em Aberto' AND d.data_vencimento < CURDATE()";
            }
            if (!empty($buscaFiltro)) {
                $bSafe = mysqli_real_escape_string($link, $buscaFiltro);
                $whereDesp[] = "(d.descricao LIKE '%$bSafe%' OR d.numero_documento LIKE '%$bSafe%' OR f.razao_social LIKE '%$bSafe%' OR f.nome_fantasia LIKE '%$bSafe%')";
            }

            $sqlWhereDesp = "WHERE " . implode(" AND ", $whereDesp);

            $queryList = "
                SELECT d.*, 
                       f.razao_social, f.nome_fantasia, f.cpf_cnpj, f.telefone as fornecedor_telefone,
                       cc.nome as centro_custo_nome, cc.cor as centro_custo_cor,
                       (SELECT COUNT(*) FROM DespesaArquivos da WHERE da.id_despesa = d.id_despesa) as total_anexos
                FROM Despesas d
                JOIN Fornecedores f ON d.id_fornecedor = f.id_fornecedor
                LEFT JOIN CentrosCusto cc ON d.id_centro_custo = cc.id_centro_custo
                $sqlWhereDesp
                ORDER BY d.data_vencimento ASC, d.id_despesa ASC
            ";

            $resList = @DBExecute($link, $queryList);
            $despesas = [];
            if ($resList) {
                while ($row = mysqli_fetch_assoc($resList)) {
                    // Determina se está atrasada dinamicamente
                    $isAtrasada = ($row['status'] === 'Em Aberto' && $row['data_vencimento'] < date('Y-m-d'));
                    $row['is_atrasada'] = $isAtrasada;
                    $despesas[] = $row;
                }
            }

            $response['success'] = true;
            $response['mes'] = $mesFiltro;
            $response['data'] = $despesas;
            break;

        case 'obter_totais_despesas':
            $mesTot = trim($_POST['mes'] ?? $_GET['mes'] ?? date('Y-m'));
            if (!preg_match('/^\d{4}-\d{2}$/', $mesTot)) {
                $mesTot = date('Y-m');
            }

            $qTot = "
                SELECT 
                    COALESCE(SUM(CASE WHEN status = 'Em Aberto' THEN valor ELSE 0 END), 0) as total_aberto,
                    COALESCE(SUM(CASE WHEN status = 'Liquidada' THEN valor_pago ELSE 0 END), 0) as total_pago,
                    COALESCE(SUM(CASE WHEN status = 'Em Aberto' AND data_vencimento < CURDATE() THEN valor ELSE 0 END), 0) as total_atrasado,
                    COALESCE(SUM(CASE WHEN status != 'Cancelada' THEN valor ELSE 0 END), 0) as total_geral,
                    COUNT(CASE WHEN status = 'Em Aberto' THEN 1 END) as qtd_aberto,
                    COUNT(CASE WHEN status = 'Liquidada' THEN 1 END) as qtd_liquidada,
                    COUNT(CASE WHEN status = 'Em Aberto' AND data_vencimento < CURDATE() THEN 1 END) as qtd_atrasada
                FROM Despesas
                WHERE data_competencia = '$mesTot' AND (recorrencia_ativa = 0 OR data_competencia = '$mesTot')
            ";
            $resTot = @DBExecute($link, $qTot);
            $totais = [
                'total_aberto' => 0.00,
                'total_pago' => 0.00,
                'total_atrasado' => 0.00,
                'total_geral' => 0.00,
                'qtd_aberto' => 0,
                'qtd_liquidada' => 0,
                'qtd_atrasada' => 0
            ];
            if ($resTot && $rT = mysqli_fetch_assoc($resTot)) {
                $totais = [
                    'total_aberto' => (float)$rT['total_aberto'],
                    'total_pago' => (float)$rT['total_pago'],
                    'total_atrasado' => (float)$rT['total_atrasado'],
                    'total_geral' => (float)$rT['total_geral'],
                    'qtd_aberto' => (int)$rT['qtd_aberto'],
                    'qtd_liquidada' => (int)$rT['qtd_liquidada'],
                    'qtd_atrasada' => (int)$rT['qtd_atrasada']
                ];
            }
            $response['success'] = true;
            $response['data'] = $totais;
            break;

        case 'salvar_despesa':
            $idDespesa = (int)($_POST['id_despesa'] ?? 0);
            $tipo = trim($_POST['tipo'] ?? 'avulsa');
            if (!in_array($tipo, ['avulsa', 'parcelada', 'recorrente'])) {
                $tipo = 'avulsa';
            }

            $idFornecedor = (int)($_POST['id_fornecedor'] ?? 0);
            $idCentroCusto = !empty($_POST['id_centro_custo']) ? (int)$_POST['id_centro_custo'] : null;
            $descricao = trim($_POST['descricao'] ?? '');
            $dataVencimento = trim($_POST['data_vencimento'] ?? date('Y-m-d'));
            $numDoc = trim($_POST['numero_documento'] ?? '');
            $observacoes = trim($_POST['observacoes'] ?? '');

            // Tratar valor monetário (aceita R$ 1.250,50 ou 1250.50)
            $valorRaw = $_POST['valor'] ?? '0';
            if (is_string($valorRaw)) {
                $valorClean = preg_replace('/[^\d,.]/', '', $valorRaw);
                if (strpos($valorClean, ',') !== false && strpos($valorClean, '.') !== false) {
                    $valorClean = str_replace('.', '', $valorClean);
                    $valorClean = str_replace(',', '.', $valorClean);
                } elseif (strpos($valorClean, ',') !== false) {
                    $valorClean = str_replace(',', '.', $valorClean);
                }
                $valor = (float)$valorClean;
            } else {
                $valor = (float)$valorRaw;
            }

            if ($idFornecedor <= 0) {
                $response['message'] = "Por favor, selecione o fornecedor.";
                break;
            }
            if (empty($descricao)) {
                $response['message'] = "A descrição da despesa é obrigatória.";
                break;
            }
            if ($valor <= 0) {
                $response['message'] = "O valor da despesa deve ser maior que zero.";
                break;
            }
            if (!strtotime($dataVencimento)) {
                $response['message'] = "Data de vencimento inválida.";
                break;
            }

            $competencia = date('Y-m', strtotime($dataVencimento));
            $descSafe = mysqli_real_escape_string($link, $descricao);
            $numDocSafe = mysqli_real_escape_string($link, $numDoc);
            $obsSafe = mysqli_real_escape_string($link, $observacoes);
            $idCCVal = $idCentroCusto ? $idCentroCusto : "NULL";

            // Se for EDIÇÃO de despesa existente
            if ($idDespesa > 0) {
                $qUpd = "UPDATE Despesas SET 
                            id_fornecedor = $idFornecedor,
                            id_centro_custo = $idCCVal,
                            descricao = '$descSafe',
                            data_competencia = '$competencia',
                            data_vencimento = '$dataVencimento',
                            valor = $valor,
                            numero_documento = '$numDocSafe',
                            observacoes = '$obsSafe'
                         WHERE id_despesa = $idDespesa";
                if (@DBExecute($link, $qUpd)) {
                    $response['success'] = true;
                    $response['message'] = "Despesa atualizada com sucesso!";
                    $response['id_despesa'] = $idDespesa;
                } else {
                    $response['message'] = "Erro ao atualizar despesa: " . mysqli_error($link);
                }
                break;
            }

            // Se for CRIAÇÃO DE NOVA DESPESA
            if ($tipo === 'parcelada') {
                $totalParcelas = max(2, min(120, (int)($_POST['total_parcelas'] ?? 2)));
                $tipoValor = trim($_POST['tipo_valor_parcela'] ?? 'parcela'); // 'total' ou 'parcela'

                $valorPorParcela = ($tipoValor === 'total') ? round($valor / $totalParcelas, 2) : $valor;

                $idPai = null;
                $criadas = 0;

                // Gerar parcelas
                for ($p = 1; $p <= $totalParcelas; $p++) {
                    $vencParcela = date('Y-m-d', strtotime("+" . ($p - 1) . " month", strtotime($dataVencimento)));
                    $compParcela = date('Y-m', strtotime($vencParcela));
                    $descParcela = $descSafe . " ($p/$totalParcelas)";
                    $idPaiVal = $idPai ? $idPai : "NULL";

                    $qInsP = "INSERT INTO Despesas (
                                id_fornecedor, id_centro_custo, descricao, tipo, status,
                                data_competencia, data_vencimento, valor, numero_documento,
                                observacoes, id_despesa_pai, parcela_atual, total_parcelas
                              ) VALUES (
                                $idFornecedor, $idCCVal, '$descParcela', 'parcelada', 'Em Aberto',
                                '$compParcela', '$vencParcela', $valorPorParcela, '$numDocSafe',
                                '$obsSafe', $idPaiVal, $p, $totalParcelas
                              )";
                    if (@DBExecute($link, $qInsP)) {
                        $novoId = mysqli_insert_id($link);
                        if ($p === 1) {
                            $idPai = $novoId;
                            // Auto-vincular a 1ª parcela a si mesma como pai se desejado
                            @DBExecute($link, "UPDATE Despesas SET id_despesa_pai = $idPai WHERE id_despesa = $idPai");
                        }
                        $criadas++;
                    }
                }

                $response['success'] = true;
                $response['message'] = "Foram geradas $criadas parcelas com sucesso!";
                $response['id_despesa'] = $idPai;

            } elseif ($tipo === 'recorrente') {
                $diaVenc = (int)date('d', strtotime($dataVencimento));
                if ($diaVenc <= 0 || $diaVenc > 31) $diaVenc = 10;

                // 1. Cadastrar a Matriz Recorrente
                $qInsMatriz = "INSERT INTO Despesas (
                                id_fornecedor, id_centro_custo, descricao, tipo, status,
                                data_competencia, data_vencimento, valor, numero_documento,
                                observacoes, recorrencia_ativa, dia_vencimento_recorrencia,
                                parcela_atual, total_parcelas
                               ) VALUES (
                                $idFornecedor, $idCCVal, '$descSafe', 'recorrente', 'Em Aberto',
                                '$competencia', '$dataVencimento', $valor, '$numDocSafe',
                                '$obsSafe', 1, $diaVenc, 1, 1
                               )";
                if (@DBExecute($link, $qInsMatriz)) {
                    $idMatriz = mysqli_insert_id($link);
                    // A própria matriz representa a primeira competência cadastrada
                    @DBExecute($link, "UPDATE Despesas SET id_despesa_pai = $idMatriz WHERE id_despesa = $idMatriz");
                    $response['success'] = true;
                    $response['message'] = "Despesa recorrente cadastrada e ativada!";
                    $response['id_despesa'] = $idMatriz;
                } else {
                    $response['message'] = "Erro ao cadastrar regra recorrente: " . mysqli_error($link);
                }

            } else {
                // Avulsa
                $qInsAvulsa = "INSERT INTO Despesas (
                                id_fornecedor, id_centro_custo, descricao, tipo, status,
                                data_competencia, data_vencimento, valor, numero_documento,
                                observacoes, parcela_atual, total_parcelas
                               ) VALUES (
                                $idFornecedor, $idCCVal, '$descSafe', 'avulsa', 'Em Aberto',
                                '$competencia', '$dataVencimento', $valor, '$numDocSafe',
                                '$obsSafe', 1, 1
                               )";
                if (@DBExecute($link, $qInsAvulsa)) {
                    $idNovo = mysqli_insert_id($link);
                    $response['success'] = true;
                    $response['message'] = "Despesa cadastrada com sucesso!";
                    $response['id_despesa'] = $idNovo;
                } else {
                    $response['message'] = "Erro ao cadastrar despesa: " . mysqli_error($link);
                }
            }
            break;

        case 'liquidar_despesa':
            $idDespesa = (int)($_POST['id_despesa'] ?? 0);
            if ($idDespesa <= 0) {
                $response['message'] = "ID da despesa inválido.";
                break;
            }

            $dtPag = trim($_POST['data_pagamento'] ?? date('Y-m-d H:i:s'));
            if (strlen($dtPag) === 10) {
                $dtPag .= ' ' . date('H:i:s');
            }
            $formaPag = trim($_POST['forma_pagamento'] ?? 'Pix');
            $formaPagSafe = mysqli_real_escape_string($link, $formaPag);

            $valPagoRaw = $_POST['valor_pago'] ?? null;
            if ($valPagoRaw !== null && $valPagoRaw !== '') {
                $vClean = preg_replace('/[^\d,.]/', '', $valPagoRaw);
                if (strpos($vClean, ',') !== false && strpos($vClean, '.') !== false) {
                    $vClean = str_replace('.', '', $vClean);
                    $vClean = str_replace(',', '.', $vClean);
                } elseif (strpos($vClean, ',') !== false) {
                    $vClean = str_replace(',', '.', $vClean);
                }
                $valorPago = (float)$vClean;
            } else {
                // Puxa o valor da despesa do banco
                $resV = @DBExecute($link, "SELECT valor FROM Despesas WHERE id_despesa = $idDespesa");
                $valorPago = ($resV && $rV = mysqli_fetch_assoc($resV)) ? (float)$rV['valor'] : 0.00;
            }

            $qLiq = "UPDATE Despesas SET 
                        status = 'Liquidada',
                        data_pagamento = '$dtPag',
                        valor_pago = $valorPago,
                        forma_pagamento = '$formaPagSafe'
                     WHERE id_despesa = $idDespesa";
            if (@DBExecute($link, $qLiq)) {
                $response['success'] = true;
                $response['message'] = "Despesa liquidada com sucesso!";
            } else {
                $response['message'] = "Erro ao liquidar despesa: " . mysqli_error($link);
            }
            break;

        case 'reverter_liquidacao_despesa':
            $idDespesa = (int)($_POST['id_despesa'] ?? 0);
            if ($idDespesa <= 0) {
                $response['message'] = "ID da despesa inválido.";
                break;
            }
            $qRev = "UPDATE Despesas SET 
                        status = 'Em Aberto',
                        data_pagamento = NULL,
                        valor_pago = 0.00,
                        forma_pagamento = NULL
                     WHERE id_despesa = $idDespesa";
            if (@DBExecute($link, $qRev)) {
                $response['success'] = true;
                $response['message'] = "Liquidação revertida com sucesso! A despesa retornou para 'Em Aberto'.";
            } else {
                $response['message'] = "Erro ao reverter liquidação: " . mysqli_error($link);
            }
            break;

        case 'cancelar_despesa':
            $idDespesa = (int)($_POST['id_despesa'] ?? 0);
            if ($idDespesa <= 0) {
                $response['message'] = "ID da despesa inválido.";
                break;
            }
            if (@DBExecute($link, "UPDATE Despesas SET status = 'Cancelada' WHERE id_despesa = $idDespesa")) {
                $response['success'] = true;
                $response['message'] = "Despesa cancelada.";
            } else {
                $response['message'] = "Erro ao cancelar despesa: " . mysqli_error($link);
            }
            break;

        case 'excluir_despesa':
            $idDespesa = (int)($_POST['id_despesa'] ?? 0);
            if ($idDespesa <= 0) {
                $response['message'] = "ID da despesa inválido.";
                break;
            }
            if (@DBExecute($link, "DELETE FROM Despesas WHERE id_despesa = $idDespesa")) {
                $response['success'] = true;
                $response['message'] = "Despesa excluída com sucesso!";
            } else {
                $response['message'] = "Erro ao excluir: " . mysqli_error($link);
            }
            break;

        case 'listar_recorrencias_regras':
            $qRegras = "
                SELECT d.*, f.razao_social, f.nome_fantasia, cc.nome as centro_custo_nome, cc.cor as centro_custo_cor
                FROM Despesas d
                JOIN Fornecedores f ON d.id_fornecedor = f.id_fornecedor
                LEFT JOIN CentrosCusto cc ON d.id_centro_custo = cc.id_centro_custo
                WHERE d.tipo = 'recorrente' AND (d.id_despesa_pai = d.id_despesa OR d.id_despesa_pai IS NULL)
                ORDER BY d.recorrencia_ativa DESC, d.descricao ASC
            ";
            $resRegras = @DBExecute($link, $qRegras);
            $regras = [];
            if ($resRegras) {
                while ($rRow = mysqli_fetch_assoc($resRegras)) {
                    $regras[] = $rRow;
                }
            }
            $response['success'] = true;
            $response['data'] = $regras;
            break;

        case 'obter_regra_recorrente':
            $idDespesa = (int)($_POST['id_despesa'] ?? $_GET['id_despesa'] ?? 0);
            if ($idDespesa <= 0) {
                $response['message'] = "ID da regra inválido.";
                break;
            }
            $resR = @DBExecute($link, "SELECT * FROM Despesas WHERE id_despesa = $idDespesa AND tipo = 'recorrente' LIMIT 1");
            if ($resR && $rowR = mysqli_fetch_assoc($resR)) {
                $response['success'] = true;
                $response['data'] = $rowR;
            } else {
                $response['message'] = "Regra recorrente não encontrada.";
            }
            break;

        case 'salvar_template_recorrencia':
            $idDespesa = (int)($_POST['id_despesa'] ?? 0);
            if ($idDespesa <= 0) {
                $response['message'] = "ID da regra recorrente inválido.";
                break;
            }
            $idFornecedor = (int)($_POST['id_fornecedor'] ?? 0);
            $idCentroCusto = !empty($_POST['id_centro_custo']) ? (int)$_POST['id_centro_custo'] : null;
            $descricao = trim($_POST['descricao'] ?? '');
            $diaVenc = max(1, min(31, (int)($_POST['dia_vencimento'] ?? 10)));
            $observacoes = trim($_POST['observacoes'] ?? '');
            $recorrenciaAtiva = isset($_POST['recorrencia_ativa']) ? (int)$_POST['recorrencia_ativa'] : 1;

            $valRaw = $_POST['valor'] ?? '0';
            $vClean = preg_replace('/[^\d,.]/', '', $valRaw);
            if (strpos($vClean, ',') !== false && strpos($vClean, '.') !== false) {
                $vClean = str_replace('.', '', $vClean);
                $vClean = str_replace(',', '.', $vClean);
            } elseif (strpos($vClean, ',') !== false) {
                $vClean = str_replace(',', '.', $vClean);
            }
            $valor = (float)$vClean;

            if ($idFornecedor <= 0) {
                $response['message'] = "Selecione o fornecedor.";
                break;
            }
            if (empty($descricao)) {
                $response['message'] = "A descrição é obrigatória.";
                break;
            }
            if ($valor <= 0) {
                $response['message'] = "O valor base deve ser maior que zero.";
                break;
            }

            $descSafe = mysqli_real_escape_string($link, $descricao);
            $obsSafe = mysqli_real_escape_string($link, $observacoes);
            $idCCVal = $idCentroCusto ? $idCentroCusto : "NULL";

            $qUpdTemplate = "UPDATE Despesas SET 
                                id_fornecedor = $idFornecedor,
                                id_centro_custo = $idCCVal,
                                descricao = '$descSafe',
                                valor = $valor,
                                dia_vencimento_recorrencia = $diaVenc,
                                observacoes = '$obsSafe',
                                recorrencia_ativa = $recorrenciaAtiva
                             WHERE id_despesa = $idDespesa AND tipo = 'recorrente'";
            if (@DBExecute($link, $qUpdTemplate)) {
                $response['success'] = true;
                $response['message'] = "Template da recorrência atualizado com sucesso!";
            } else {
                $response['message'] = "Erro ao atualizar template: " . mysqli_error($link);
            }
            break;

        case 'alternar_status_recorrencia':
            $idDespesa = (int)($_POST['id_despesa'] ?? 0);
            $novoStatus = (int)($_POST['ativo'] ?? 1);
            if ($idDespesa <= 0) {
                $response['message'] = "ID da regra inválido.";
                break;
            }
            if (@DBExecute($link, "UPDATE Despesas SET recorrencia_ativa = $novoStatus WHERE id_despesa = $idDespesa")) {
                $response['success'] = true;
                $response['message'] = $novoStatus ? "Recorrência reativada!" : "Recorrência pausada.";
            } else {
                $response['message'] = "Erro ao alternar status da recorrência: " . mysqli_error($link);
            }
            break;

        // =========================================================================
        // MÓDULO FINANCEIRO: ANEXOS DE DESPESAS (OCI S3 OU LOCAL)
        // =========================================================================
        case 'upload_anexo_despesa':
            $idDespesa = (int)($_POST['id_despesa'] ?? 0);
            $tipoDoc = trim($_POST['tipo_documento'] ?? 'Outro');
            if ($idDespesa <= 0) {
                $response['message'] = "ID da despesa não fornecido.";
                break;
            }
            if (!isset($_FILES['arquivo']) || $_FILES['arquivo']['error'] !== UPLOAD_ERR_OK) {
                $response['message'] = "Arquivo inválido ou não enviado.";
                break;
            }

            if ($_FILES['arquivo']['size'] > 15 * 1024 * 1024) {
                $response['message'] = "O arquivo excede o limite de 15MB.";
                break;
            }

            $nomeOriginal = $_FILES['arquivo']['name'];
            $extensao = strtolower(pathinfo($nomeOriginal, PATHINFO_EXTENSION));
            $caminhoTemp = $_FILES['arquivo']['tmp_name'];
            $tamanhoBytes = $_FILES['arquivo']['size'];

            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mimeType = $finfo->file($caminhoTemp) ?: 'application/octet-stream';

            // Carregar URL do bucket Oracle
            $resConf = @DBExecute($link, "SELECT api_oracle_url FROM ConfiguracoesEmissor LIMIT 1");
            $urlBucketPreauth = '';
            if ($resConf && $rConf = mysqli_fetch_assoc($resConf)) {
                $urlBucketPreauth = trim($rConf['api_oracle_url'] ?? '');
            }

            $urlPublica = '';
            $uploadSucesso = false;

            if (!empty($urlBucketPreauth)) {
                if (substr($urlBucketPreauth, -1) !== '/') {
                    $urlBucketPreauth .= '/';
                }
                $nomeBucket = 'despesas/' . time() . '_' . $idDespesa . '_' . substr(md5(uniqid()), 0, 8) . '.' . $extensao;
                $urlUpload = $urlBucketPreauth . $nomeBucket;
                $conteudo = file_get_contents($caminhoTemp);

                $ch = curl_init($urlUpload);
                curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT');
                curl_setopt($ch, CURLOPT_POSTFIELDS, $conteudo);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_HTTPHEADER, [
                    'Content-Type: ' . $mimeType,
                    'Content-Length: ' . strlen($conteudo)
                ]);
                $resCurl = curl_exec($ch);
                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);

                if ($httpCode >= 200 && $httpCode < 300) {
                    $urlPublica = $urlUpload;
                    $uploadSucesso = true;
                }
            }

            // Fallback para pasta local se OCI não estiver configurado ou falhar
            if (!$uploadSucesso) {
                $uploadDir = dirname(__DIR__) . '/media/despesas/';
                if (!is_dir($uploadDir)) {
                    @mkdir($uploadDir, 0775, true);
                }
                $localFilename = time() . '_' . $idDespesa . '_' . substr(md5(uniqid()), 0, 8) . '.' . $extensao;
                $destinoLocal = $uploadDir . $localFilename;
                if (@move_uploaded_file($caminhoTemp, $destinoLocal)) {
                    $urlPublica = '../media/despesas/' . $localFilename;
                    $uploadSucesso = true;
                }
            }

            if (!$uploadSucesso) {
                $response['message'] = "Falha ao gravar arquivo de despesa.";
                break;
            }

            // Inserir na tabela Arquivos
            $nomeOrigSafe = mysqli_real_escape_string($link, $nomeOriginal);
            $urlPubSafe = mysqli_real_escape_string($link, $urlPublica);
            $mimeSafe = mysqli_real_escape_string($link, $mimeType);
            $tipoDocSafe = mysqli_real_escape_string($link, $tipoDoc);

            $qInsArq = "INSERT INTO Arquivos (nome_original, url_publica, tamanho_bytes, tipo_mime) 
                        VALUES ('$nomeOrigSafe', '$urlPubSafe', $tamanhoBytes, '$mimeSafe')";
            if (@DBExecute($link, $qInsArq)) {
                $idArquivo = mysqli_insert_id($link);
                $qVinculo = "INSERT INTO DespesaArquivos (id_despesa, id_arquivo, tipo_documento) 
                             VALUES ($idDespesa, $idArquivo, '$tipoDocSafe')";
                if (@DBExecute($link, $qVinculo)) {
                    $response['success'] = true;
                    $response['message'] = "Anexo salvo com sucesso!";
                    $response['id_vinculo'] = mysqli_insert_id($link);
                    $response['url_publica'] = $urlPublica;
                    $response['nome_original'] = $nomeOriginal;
                } else {
                    $response['message'] = "Erro ao vincular anexo à despesa: " . mysqli_error($link);
                }
            } else {
                $response['message'] = "Erro ao registrar anexo no banco: " . mysqli_error($link);
            }
            break;

        case 'listar_anexos_despesa':
            $idDespesa = (int)($_POST['id_despesa'] ?? $_GET['id_despesa'] ?? 0);
            if ($idDespesa <= 0) {
                $response['message'] = "ID da despesa inválido.";
                break;
            }

            $qAnx = "
                SELECT da.id_vinculo, da.tipo_documento, da.created_at,
                       a.id_arquivo, a.nome_original, a.url_publica, a.tamanho_bytes, a.tipo_mime
                FROM DespesaArquivos da
                JOIN Arquivos a ON da.id_arquivo = a.id_arquivo
                WHERE da.id_despesa = $idDespesa
                ORDER BY da.created_at DESC
            ";
            $resAnx = @DBExecute($link, $qAnx);
            $anexos = [];
            if ($resAnx) {
                while ($aRow = mysqli_fetch_assoc($resAnx)) {
                    $anexos[] = $aRow;
                }
            }
            $response['success'] = true;
            $response['data'] = $anexos;
            break;

        case 'excluir_anexo_despesa':
            $idVinculo = (int)($_POST['id_vinculo'] ?? 0);
            if ($idVinculo <= 0) {
                $response['message'] = "ID do anexo inválido.";
                break;
            }
            // Deleta o vínculo da despesa
            if (@DBExecute($link, "DELETE FROM DespesaArquivos WHERE id_vinculo = $idVinculo")) {
                $response['success'] = true;
                $response['message'] = "Anexo removido da despesa.";
            } else {
                $response['message'] = "Erro ao remover anexo: " . mysqli_error($link);
            }
            break;

        // =========================================================================
        // MÓDULO FINANCEIRO: BALANÇO CONSOLIDADO (RECEITAS VS DESPESAS)
        // =========================================================================
        case 'obter_balanco_financeiro_mes':
            $mesBal = trim($_POST['mes'] ?? $_GET['mes'] ?? date('Y-m'));
            if (!preg_match('/^\d{4}-\d{2}$/', $mesBal)) {
                $mesBal = date('Y-m');
            }

            // 1. Receitas (Faturas)
            $qRec = "
                SELECT 
                    COALESCE(SUM(CASE WHEN status = 'Liquidada' THEN valor_total_fatura ELSE 0 END), 0) as total_recebido,
                    COALESCE(SUM(CASE WHEN status = 'Em Aberto' THEN valor_total_fatura ELSE 0 END), 0) as total_a_receber,
                    COALESCE(SUM(CASE WHEN status != 'Cancelada' THEN valor_total_fatura ELSE 0 END), 0) as total_faturado
                FROM Faturas
                WHERE DATE_FORMAT(data_vencimento, '%Y-%m') = '$mesBal'
            ";
            $resRec = @DBExecute($link, $qRec);
            $totRecebido = 0.00;
            $totAReceber = 0.00;
            $totFaturado = 0.00;
            if ($resRec && $rRec = mysqli_fetch_assoc($resRec)) {
                $totRecebido = (float)$rRec['total_recebido'];
                $totAReceber = (float)$rRec['total_a_receber'];
                $totFaturado = (float)$rRec['total_faturado'];
            }

            // 2. Despesas (Contas a Pagar)
            $qDesp = "
                SELECT 
                    COALESCE(SUM(CASE WHEN status = 'Liquidada' THEN valor_pago ELSE 0 END), 0) as total_pago,
                    COALESCE(SUM(CASE WHEN status = 'Em Aberto' THEN valor ELSE 0 END), 0) as total_a_pagar,
                    COALESCE(SUM(CASE WHEN status != 'Cancelada' THEN valor ELSE 0 END), 0) as total_despesas
                FROM Despesas
                WHERE data_competencia = '$mesBal' AND (recorrencia_ativa = 0 OR data_competencia = '$mesBal')
            ";
            $resDesp = @DBExecute($link, $qDesp);
            $totPago = 0.00;
            $totAPagar = 0.00;
            $totDespesas = 0.00;
            if ($resDesp && $rDesp = mysqli_fetch_assoc($resDesp)) {
                $totPago = (float)$rDesp['total_pago'];
                $totAPagar = (float)$rDesp['total_a_pagar'];
                $totDespesas = (float)$rDesp['total_despesas'];
            }

            $saldoRealizado = $totRecebido - $totPago;
            $saldoPrevisto = $totFaturado - $totDespesas;

            $response['success'] = true;
            $response['mes'] = $mesBal;
            $response['data'] = [
                'receitas_recebidas' => $totRecebido,
                'receitas_a_receber' => $totAReceber,
                'receitas_total' => $totFaturado,
                'despesas_pagas' => $totPago,
                'despesas_a_pagar' => $totAPagar,
                'despesas_total' => $totDespesas,
                'saldo_realizado' => $saldoRealizado,
                'saldo_previsto' => $saldoPrevisto
            ];
            break;

    }
} else {
    $response['message'] = "Requisição inválida ou ação não informada.";
}

DBClose($link);

header('Content-Type: application/json; charset=utf-8');
$jsonOut = json_encode($response, JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
if ($jsonOut === false) {
    $err = json_last_error_msg();
    echo json_encode([
        'success' => false,
        'message' => 'Erro ao serializar resposta JSON: ' . $err,
        'details' => $response['message'] ?? 'Falha na codificação UTF-8'
    ]);
} else {
    echo $jsonOut;
}
?>