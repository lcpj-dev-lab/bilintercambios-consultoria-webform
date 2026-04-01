<?php
require __DIR__ . '/functions.php';

// ===== HANDLER AJAX PARA CONSULTA DE DISPONIBILIDADE =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'consultar_disponibilidade') {
    header('Content-Type: application/json');
    
    try {
        // Preparar dados para webhook
        $tipoAgendamento = $_POST['tipoAgendamento'] ?? '';
        $opcaoInteresse = $_POST['opcaoInteresse'] ?? '';
        $dataNascimento = $_POST['dataNascimento'] ?? '';
        $telefone = $_POST['telefone'] ?? '';
        $nome = $_POST['nome'] ?? '';
        
        // Validar campos obrigatórios
        if (empty($nome) || empty($telefone) || empty($dataNascimento) || empty($opcaoInteresse)) {
            echo json_encode(['success' => false, 'error' => 'Campos obrigatórios não preenchidos']);
            exit;
        }
        
        $mapeamentoTipo = mapearTipoAgendamento($tipoAgendamento);
        $idSolicitacao = gerarIdSolicitacao($telefone);
        $produto = mapearProdutoInteresse($opcaoInteresse);
        $dtNasc = formatarDataParaWebhook($dataNascimento);
        
        $dadosDisponibilidade = [
            'idSolicitacao' => $idSolicitacao,
            'tipoConsultoria' => $mapeamentoTipo['tipoConsultoria'],
            'produto' => $produto,
            'dt_nasc' => $dtNasc
        ];
        
        // Chamar webhook
        $disponibilidade = consultarDisponibilidade($dadosDisponibilidade);
        
        if ($disponibilidade) {
            // Processar resposta (aceita ambos os formatos)
            if (isset($disponibilidade[0]['diasDisponiveis'])) {
                $daysOpts = $disponibilidade[0]['diasDisponiveis'];
            } else if (isset($disponibilidade['diasDisponiveis'])) {
                $daysOpts = $disponibilidade['diasDisponiveis'];
            } else {
                echo json_encode(['success' => false, 'error' => 'Formato de resposta não reconhecido']);
                exit;
            }
            
            echo json_encode(['success' => true, 'dias' => $daysOpts]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Não foi possível consultar a disponibilidade']);
        }
    } catch (Exception $e) {
        error_log('Erro AJAX disponibilidade: ' . $e->getMessage());
        echo json_encode(['success' => false, 'error' => 'Erro interno do servidor']);
    }
    exit;
}

// ===== HANDLER PARA CONFIRMAÇÃO DE AGENDAMENTO (AJAX ou FORM NORMAL) =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['action'])) {
    // Se não tem 'action', é o submit final do formulário
    
    $nome = htmlspecialchars($_POST['nome'] ?? '');
    $email = filter_var($_POST['email'] ?? '', FILTER_SANITIZE_EMAIL);
    $telefone = preg_replace('/[^0-9]/', '', htmlspecialchars($_POST['telefone'] ?? ''));
    $dataNascimento = htmlspecialchars($_POST['dataNascimento'] ?? '');
    $sexo = htmlspecialchars($_POST['sexo'] ?? '');
    $nomeViajante = htmlspecialchars($_POST['nomeViajante'] ?? '');
    $parentesco = htmlspecialchars($_POST['parentesco'] ?? '');
    $parentescoOutro = htmlspecialchars($_POST['parentescoOutro'] ?? '');
    $tipoAgendamento = htmlspecialchars($_POST['tipoAgendamento'] ?? 'online');
    $tipoContato = htmlspecialchars($_POST['tipoContato'] ?? 'viajante');
    $opcaoInteresse = htmlspecialchars($_POST['opcaoInteresse'] ?? '');
    $diaConsultoria = htmlspecialchars($_POST['diaConsultoria'] ?? '');
    $dataConsultoria = htmlspecialchars($_POST['dataConsultoria'] ?? '');
    $horaConsultoria = htmlspecialchars($_POST['horaConsultoria'] ?? '');
    
    // ===== NOVOS CAMPOS UTM =====
    $utmSource = sanitizarUTM($_POST['utm_source'] ?? '');
    $utmMedium = sanitizarUTM($_POST['utm_medium'] ?? '');
    $utmCampaign = sanitizarUTM($_POST['utm_campaign'] ?? '');
    $utmTerm = sanitizarUTM($_POST['utm_term'] ?? '');
    $utmContent = sanitizarUTM($_POST['utm_content'] ?? '');
    
    // Validar campos obrigatórios
    if (empty($nome) || empty($email) || empty($telefone) || empty($diaConsultoria) || empty($horaConsultoria)) {
        if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
            // Requisição AJAX
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => 'Campos obrigatórios não preenchidos']);
            exit;
        } else {
            // Requisição normal
            $errorMessage = "Por favor, preencha todos os campos obrigatórios.";
            header("Location:?error=" . urlencode($errorMessage));
            exit;
        }
    }
    
    // Preparar dados para webhook de confirmação
    $mapeamentoTipo = mapearTipoAgendamento($tipoAgendamento);
    $mapeamentoContato = mapearTipoContato($tipoContato, 
        ($parentesco === 'Outro' && !empty($parentescoOutro)) ? $parentescoOutro : $parentesco
    );
    
    // Determinar nome do viajante baseado no tipo de contato
    $nomeViajanteFinal = ($tipoContato === 'viajante') ? $nome : $nomeViajante;
    
    $dadosConfirmacao = [
        'canalOrigem' => $mapeamentoTipo['canalOrigem'],
        'qualificacao' => $mapeamentoContato['qualificacao'],
        'parentesco' => $mapeamentoContato['parentesco'],
        'nome' => $nome,
        'email' => $email,
        'telefone' => $telefone,
        'nomeViajante' => $nomeViajanteFinal,
        'dataNascimento' => formatarDataParaWebhook($dataNascimento),
        'sexo' => formatarSexo($sexo),
        'produtoInteresse' => mapearProdutoInteresse($opcaoInteresse),
        'tipoAtendimento' => $mapeamentoTipo['tipoAtendimento'],
        'modalidade' => $mapeamentoTipo['modalidade'],
        'dataHoraConsultoria' => formatarDataHoraISO($dataConsultoria, $horaConsultoria),
        'dataConsultoriaFormatada' => formatarDataConsultoriaLegivel($diaConsultoria, $horaConsultoria),
        'diaConsultoria' => $diaConsultoria,
        'dataConsultoria' => $dataConsultoria,
        'horaConsultoria' => $horaConsultoria,
        'timestamp' => time() * 1000,
        // ===== NOVOS CAMPOS UTM =====
        'utm_source' => $utmSource,
        'utm_medium' => $utmMedium,
        'utm_campaign' => $utmCampaign,
        'utm_term' => $utmTerm,
        'utm_content' => $utmContent
    ];
    
    // Chamar webhook de confirmação
    $resultado = confirmarAgendamento($dadosConfirmacao);
    
    if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        // Requisição AJAX - retornar JSON
        header('Content-Type: application/json');
        if ($resultado) {
            echo json_encode($resultado);
        } else {
            echo json_encode(['success' => false, 'error' => 'Falha ao realizar o agendamento']);
        }
    } else {
        // Requisição normal - redirect como antes
        if ($resultado) {
            $successMessage = "Agendamento realizado com sucesso! ";
            $successMessage .= "Você receberá uma mensagem no whatsapp confirmando as informações do agendamento.";
            header("Location:?success=" . urlencode($successMessage));
        } else {
            $errorMessage = "Falha ao realizar o agendamento. Contate o administrador.";
            header("Location:?error=" . urlencode($errorMessage));
        }
    }
    exit;
}

// Resto do seu código PHP original continua aqui...
$loadDate = isset($_GET['loadDate']);
$daysOpts = [];

// Mensagens de sucesso ou erro
$successMessage = $_GET['success'] ?? null;
$errorMessage = $_GET['error'] ?? null;

?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
	<!-- Google Tag Manager -->
	<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':
	new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],
	j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src=
	'https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);
	})(window,document,'script','dataLayer','GTM-TZQKVK6N');</script>
	<!-- End Google Tag Manager -->
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Agendamento de consultoria</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css" rel="stylesheet">
  <style>
    body { 
      background-color: #133157; 
      padding: 0.5rem;
    }
    .site-footer { background-color: #081F38; }
    hr { border-top: 3px solid white; }
    .bg-dark { background-color: #081F38 !important; }
    .footer-text { transition: color 0.3s ease, transform 0.3s ease; animation: textGrow 1s ease-in-out; }
    
    @keyframes textGrow { 0% { transform: scale(1); } 50% { transform: scale(1.2); } 100% { transform: scale(1); } }
    .footer-icon { 
      font-size: 2rem;
      margin: 0 0.5rem; 
      transition: transform 0.3s ease, color 0.3s ease; 
      animation: iconGrow 1s ease-in-out; 
    }
    .footer-icon:hover { transform: scale(1.2); color: #ffc107; }
    @keyframes iconGrow { 0% { transform: scale(1); } 50% { transform: scale(1.2); } 100% { transform: scale(1); } }
    
    .form-container { 
      max-width: 100%;
      margin: auto; 
      width: 100%;
      box-sizing: border-box;
    }
    
    .text-primary { color: #133157 !important; }
    .logo-img { 
      max-width: 120px;
      height: auto;
    }
    
    .btn-primary, .btn-success, .btn-outline-secondary { 
      background-color: #123A6F;
      min-height: 48px;
      padding: 0.75rem 1.25rem;
      font-size: 1rem;
      border-radius: 0.5rem;
    }
    .btn-primary:hover { background-color: #0D2A4D; }
    .text-red { color: red; }
    
    .progress-container {
      display: flex;
      justify-content: space-between;
      margin-bottom: 1.5rem;
      position: relative;
      padding: 0 0.5rem;
    }
    
    .progress-line {
      position: absolute;
      top: 20px;
      left: 15%;
      height: 3px;
      background-color: #e9ecef;
      width: 70%;
      z-index: 1;
    }
    
    .progress-line-fill {
      height: 100%;
      background: linear-gradient(90deg, #133157, #2c5aa0);
      width: 0%;
      transition: width 0.4s ease;
    }
    
    .step {
      width: 35px;
      height: 35px;
      border-radius: 50%;
      background-color: #e9ecef;
      color: #6c757d;
      display: flex;
      align-items: center;
      justify-content: center;
      font-weight: bold;
      font-size: 0.8rem;
      position: relative;
      z-index: 2;
      cursor: pointer;
      transition: all 0.3s ease;
    }
    
    .step.active {
      background: linear-gradient(135deg, #133157, #2c5aa0);
      color: white;
      box-shadow: 0 3px 10px rgba(19, 49, 87, 0.4);
      transform: scale(1.1);
    }
    
    .step.completed {
      background: linear-gradient(135deg, #0d47a1, #1976d2);
      color: white;
    }
    
    .step.completed::after {
      content: "✓";
      font-size: 0.9rem;
    }
    
    .step.hidden {
      opacity: 0.3;
      transform: scale(0.8);
      pointer-events: none;
    }
    
    .step-label {
      position: absolute;
      top: 40px;
      width: 70px;
      margin-left: -17px;
      text-align: center;
      font-size: 0.65rem;
      color: #6c757d;
      font-weight: 500;
      line-height: 1.1;
    }
    
    .step.active .step-label {
      color: #133157;
      font-weight: bold;
    }
    
    .form-step {
      display: none;
      animation: fadeIn 0.4s ease;
      padding: 1rem;
    }
    
    .form-step.active {
      display: block;
    }
    
    @keyframes fadeIn {
      from { opacity: 0; transform: translateY(10px); }
      to { opacity: 1; transform: translateY(0); }
    }
    
    .form-step h4 {
      font-size: 1.25rem;
      margin-bottom: 1.5rem !important;
      text-align: center;
    }
    
    #step-1 .mb-3 {
      margin-bottom: 1.5rem !important;
    }
    
    #step-1 .mb-3:last-of-type {
      margin-bottom: 1rem !important;
    }
    
    .form-control, .form-select {
      min-height: 48px;
      font-size: 1rem;
      padding: 0.75rem;
      border-radius: 0.5rem;
      border: 2px solid #dee2e6;
    }
    
    .form-control:focus, .form-select:focus {
      border-color: #133157;
      box-shadow: 0 0 0 0.2rem rgba(19, 49, 87, 0.25);
    }
    
    .form-label {
      font-size: 1rem;
      font-weight: 600;
      margin-bottom: 0.75rem;
      display: block;
    }
    
    .form-check {
      margin-bottom: 0.75rem;
    }
    
    .form-check-input {
      width: 1.25em;
      height: 1.25em;
      margin-top: 0.125em;
    }
    
    .form-check-label {
      font-size: 1rem;
      padding-left: 0.5rem;
      line-height: 1.4;
    }
    
    .row-2-cols {
      display: flex;
      flex-direction: column;
      gap: 0;
    }
    
    .row-2-cols .col {
      flex: 1;
    }
    
    .row-2-cols .mb-3 {
      margin-bottom: 1rem !important;
    }
    
    .step-navigation {
      display: flex;
      flex-direction: column;
      gap: 1rem;
      margin-top: 2rem;
      padding: 0 1rem;
    }
    
    .btn-step {
      width: 100%;
      min-height: 50px;
      padding: 0.875rem 1.5rem;
      font-size: 1.1rem;
      font-weight: 600;
    }
    
    .info-box {
      background-color: #f8f9fa;
      border-left: 4px solid #133157;
      padding: 1rem;
      margin: 1rem 0;
      border-radius: 0 0.5rem 0.5rem 0;
      font-size: 0.95rem;
      line-height: 1.5;
    }
    
    .info-box.warning {
      border-left-color: #ffc107;
      background-color: #fff3cd;
    }
    
    .confirmation-card {
      background: linear-gradient(135deg, #f8f9fa, #e9ecef);
      border-radius: 0.5rem;
      padding: 1.25rem;
      margin: 1rem 0;
    }
    
    .confirmation-item {
      padding: 0.75rem 0;
      border-bottom: 1px solid #dee2e6;
      font-size: 0.95rem;
    }
    
    .confirmation-item:last-child {
      border-bottom: none;
    }
    
    .confirmation-label {
      font-weight: 600;
      color: #495057;
      display: block;
      margin-bottom: 0.25rem;
    }
    
    .confirmation-value {
      color: #212529;
      margin-left: 0;
    }
    
    .footer-text {
      font-size: 0.9rem;
      margin-bottom: 0.5rem;
    }
    
    .spinner-border {
      width: 2.5rem;
      height: 2.5rem;
    }
    
    .text-center .spinner-border {
      margin-bottom: 1rem;
    }
    
    .alert {
      font-size: 0.95rem;
      padding: 1rem;
      border-radius: 0.5rem;
    }
    
    @media (min-width: 576px) {
      body {
        padding: 1rem;
      }
      
      .form-container {
        max-width: 540px;
      }
      
      .logo-img {
        max-width: 130px;
      }
      
      .step {
        width: 38px;
        height: 38px;
        font-size: 0.85rem;
      }
      
      .step-label {
        font-size: 0.7rem;
        width: 75px;
        margin-left: -18px;
      }
      
      .form-step h4 {
        font-size: 1.35rem;
      }
      
      .step-navigation {
        flex-direction: row;
        justify-content: space-between;
      }
      
      .btn-step {
        width: auto;
        min-width: 140px;
      }
      
      .footer-icon {
        font-size: 2.5rem;
        margin: 0 0.75rem;
      }
    }
    
    @media (min-width: 768px) {
      body {
        padding: 2rem;
      }
      
      .form-container {
        max-width: 600px;
      }
      
      .logo-img {
        max-width: 150px;
      }
      
      .step {
        width: 40px;
        height: 40px;
        font-size: 0.875rem;
      }
      
      .step-label {
        font-size: 0.75rem;
        width: 80px;
        margin-left: -20px;
        top: 45px;
      }
      
      .form-step {
        padding: 1.1rem;
      }
      
      .form-step h4 {
        font-size: 1.4rem;
        text-align: left;
      }
      
      .step-navigation {
        padding: 0 1.1rem;
      }
      
      .row-2-cols {
        flex-direction: row;
        gap: 1rem;
      }
      
      .footer-icon {
        font-size: 3rem;
        margin: 0 1rem;
      }
      
      .footer-text {
        font-size: 1rem;
      }
    }
    
    @media (min-width: 992px) {
      .progress-line {
        left: 12%;
        width: 76%;
      }
    }
    
    .campo-condicional {
      display: none;
    }
    
    .campo-condicional.ativo {
      display: block;
    }
  </style>
</head>

<body>
  <!-- Google Tag Manager (noscript) -->
  <noscript><iframe src="https://www.googletagmanager.com/ns.html?id=GTM-TZQKVK6N" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
  <!-- End Google Tag Manager (noscript) -->
  <section class="container my-4">
    <div class="bg-light p-4 rounded-5 shadow-lg text-dark form-container row" style="background-color: #EEEEEE;">
      
      <!-- Header -->
      <header class="d-flex flex-column justify-content-center align-items-center rounded-circle mb-5">
        <a class="logo" href="https://bil.com.br">
          <img src="https://bil.com.br/wp-content/uploads/2024/01/logo-bil.png" alt="BIL Intercâmbios" class="img-fluid logo-img mb-3">
        </a>
        <div class="text-primary">
          <h2 style="font-size: 1.4rem;">Agendamento de consultorias</h2>
        </div>
      </header>
      
      <hr class="mb-4">
      
      <!-- Progress Bar -->
      <div class="progress-container">
        <div class="progress-line">
          <div class="progress-line-fill" id="progress-fill"></div>
        </div>
        <div class="step active" data-step="1">
          <div class="step-label">Interesse</div>
        </div>
        <div class="step" data-step="2">
          <div class="step-label">Contato</div>
        </div>
        <div class="step" data-step="3" id="step-viajante">
          <div class="step-label">Viajante</div>
        </div>
        <div class="step" data-step="4">
          <div class="step-label">Consultoria</div>
        </div>
        <div class="step" data-step="5">
          <div class="step-label">Resultado</div>
        </div>
      </div>
      
      <!-- Form -->
      <form id="formAgendamento" method="POST">
        
        <!-- ETAPA 1: INTERESSE -->
        <div class="form-step active" id="step-1">
          <h4 class="mb-4 text-primary">Sobre sua consultoria...</h4>
          
          <div class="mb-3">
            <label class="form-label">Como deseja? <span class="text-red">*</span></label>
            <div class="d-flex mb-2">
              <div class="form-check me-3">
                <input class="form-check-input rounded-5" type="radio" name="tipoAgendamento" id="online" value="online" required>
                <label class="form-check-label" for="online">Via telefone</label>
              </div>
              <div class="form-check">
                <input class="form-check-input rounded-5" type="radio" name="tipoAgendamento" id="presencial" value="presencial" required>
                <label class="form-check-label" for="presencial">Presencial SP</label>
              </div>
            </div>
          </div>
          
          <div class="mb-3">
            <label for="opcaoInteresse" class="form-label">E qual produto deseja conhecer? <span class="text-red">*</span></label>
            <select class="form-select rounded-5" id="opcaoInteresse" name="opcaoInteresse" required>
              <option value="">Selecione</option>
              <option value="grupos_com_guias">Grupos com Guias</option>
              <option value="idiomas">Idiomas</option>
              <option value="idiomas_trabalhos">Idiomas e trabalhos</option>
              <option value="ensino_medio">Ensino Médio</option>
              <option value="universidade">Universidade/Faculdade</option>
              <option value="baby_sitter">Baby Sitter</option>
              <option value="nenhuma">Nenhuma das Opções</option>
            </select>
          </div>
          
          <div class="mb-3">
            <label class="form-label">E essa viagem será para quem? <span class="text-red">*</span></label>
            <div class="d-flex mb-2">
              <div class="form-check me-3">
                <input class="form-check-input rounded-5" type="radio" name="tipoContato" id="para-mim" value="viajante" required>
                <label class="form-check-label" for="para-mim">Para mim</label>
              </div>
              <div class="form-check">
                <input class="form-check-input rounded-5" type="radio" name="tipoContato" id="para-outra" value="terceiro" required>
                <label class="form-check-label" for="para-outra">Para outra pessoa</label>
              </div>
            </div>
          </div>
          
          <div class="info-box" id="info-consultoria" style="display: none;">
            <i class="bi bi-info-circle me-2"></i>
            <span id="info-consultoria-text"></span>
          </div>
        </div>
        
        <!-- ETAPA 2: DADOS DO CONTATO -->
        <div class="form-step" id="step-2">
          <h4 class="mb-4 text-primary" id="titulo-step-2">Seus dados</h4>
          
          <div class="mb-3">
            <label for="nome" class="form-label" id="label-nome">Seu nome <span class="text-red">*</span></label>
            <input type="text" class="form-control rounded-5" id="nome" name="nome" required>
          </div>
          
          <!-- Campo parentesco - só aparece se for para outra pessoa -->
          <div class="mb-3 campo-condicional" id="campoParentesco">
            <label for="parentesco" class="form-label">Parentesco com o viajante <span class="text-red">*</span></label>
            <select class="form-select rounded-5" id="parentesco" name="parentesco">
              <option value="">Selecione</option>
              <option value="Pai">Pai</option>
              <option value="Mãe">Mãe</option>
              <option value="Avô">Avô</option>
              <option value="Avó">Avó</option>
              <option value="Tio">Tio</option>
              <option value="Tia">Tia</option>
              <option value="Primo(a)">Primo(a)</option>
              <option value="Guardião Legal">Guardião Legal</option>
              <option value="Outro">Outro</option>
            </select>
          </div>
          
          <div class="mb-3 campo-condicional" id="campoParentescoOutro">
            <label for="parentescoOutro" class="form-label">Especificar parentesco <span class="text-red">*</span></label>
            <input type="text" class="form-control rounded-5" id="parentescoOutro" name="parentescoOutro">
          </div>
          
          <div class="mb-3">
            <label for="email" class="form-label">Seu e-mail <span class="text-red">*</span></label>
            <input type="email" class="form-control rounded-5" id="email" name="email" required>
          </div>
          
          <div class="mb-3">
            <label for="telefone" class="form-label">Seu celular <span class="text-red">*</span></label>
            <input type="tel" class="form-control rounded-5" id="telefone" name="telefone" required>
          </div>
          
          <!-- Campos sexo + data nascimento (só aparecem se for "para mim") -->
          <div id="campos-viajante-step2" class="campo-condicional">
            <div class="row-2-cols">
              <div class="col mb-3">
                <label for="sexo" class="form-label">Seu sexo <span class="text-red">*</span></label>
                <select class="form-select rounded-5" id="sexo" name="sexo">
                  <option value="">Selecione</option>
                  <option value="masculino">Masculino</option>
                  <option value="feminino">Feminino</option>
                </select>
              </div>
              <div class="col mb-3">
                <label for="dataNascimento" class="form-label">Sua data de nascimento <span class="text-red">*</span></label>
                <input type="text" class="form-control rounded-5" id="dataNascimento" name="dataNascimento" placeholder="dd/mm/aaaa">
              </div>
            </div>
          </div>
        </div>
        
        <!-- ETAPA 3: DADOS DO VIAJANTE (só aparece se for "para outra pessoa") -->
        <div class="form-step" id="step-3">
          <h4 class="mb-4 text-primary">Dados do viajante</h4>
          
          <div class="mb-3">
            <label for="nomeViajante" class="form-label">Nome do viajante <span class="text-red">*</span></label>
            <input type="text" class="form-control rounded-5" id="nomeViajante" name="nomeViajante">
          </div>
          
          <div class="row-2-cols">
            <div class="col mb-3">
              <label for="sexoViajante" class="form-label">Sexo do viajante <span class="text-red">*</span></label>
              <select class="form-select rounded-5" id="sexoViajante" name="sexoViajante">
                <option value="">Selecione</option>
                <option value="masculino">Masculino</option>
                <option value="feminino">Feminino</option>
              </select>
            </div>
            <div class="col mb-3">
              <label for="dataNascimentoViajante" class="form-label">Data de nascimento <span class="text-red">*</span></label>
              <input type="text" class="form-control rounded-5" id="dataNascimentoViajante" name="dataNascimentoViajante" placeholder="dd/mm/aaaa">
            </div>
          </div>
          
          <div class="info-box warning">
            <i class="bi bi-exclamation-triangle me-2"></i>
            <strong>Importante:</strong> Estes dados são necessários para definirmos os produtos disponíveis para o seu perfil
          </div>
        </div>
        
        <!-- ETAPA 4: CONSULTORIA -->
        <div class="form-step" id="step-4">
          <h4 class="mb-4 text-primary">Data e hora da consultoria</h4>
          
          <div id="horarios-loading" style="display: none;">
            <div class="text-center py-4">
              <div class="spinner-border text-primary me-2" role="status">
                <span class="visually-hidden">Carregando...</span>
              </div>
              <div>
                <span>Consultando horários disponíveis...</span>
              </div>
              <div class="mt-3" id="countdown-container-horarios">
                <span class="text-muted">Aguarde <strong><span id="countdown-timer-horarios">30</span></strong> segundos, por favor.</span>
              </div>
            </div>
          </div>
          
          <div id="agendamento-loading" style="display: none;">
            <div class="text-center py-5">
              <div class="spinner-border text-primary mb-3" role="status" style="width: 3rem; height: 3rem;">
                <span class="visually-hidden">Carregando...</span>
              </div>
              <div>
                <h5 class="text-primary">Processando seu agendamento...</h5>
                <p class="text-muted">Aguarde um momento, estamos confirmando sua consultoria.</p>
              </div>
            </div>
          </div>
          
          <div id="horarios-content" style="display: none;">
            <div class="mb-3">
              <label for="diaConsultoria" class="form-label">Melhor Dia <span class="text-red">*</span></label>
              <select class="form-select rounded-5" id="diaConsultoria" name="diaConsultoria" required>
                <option value="" disabled selected>Selecione um dia</option>
              </select>
            </div>

            <div class="mb-3">
              <label for="horaConsultoria" class="form-label">Melhor Horário <span class="text-red">*</span></label>
              <select class="form-select rounded-5" id="horaConsultoria" name="horaConsultoria" required>
                <option value="" disabled selected>Selecione um horário</option>
              </select>
            </div>

            <div class="mb-3">
              <div class="form-check">
                <input class="form-check-input" type="checkbox" value="1" id="whatsapp" name="whatsapp" checked>
                <label class="form-check-label" for="whatsapp">
                  <small>Desejo atualizações da minha consultoria também por whatsapp (no mesmo telefone acima)</small>
                </label>
              </div>
            </div>
          </div>
          
          <div id="horarios-error" style="display: none;">
            <div class="alert alert-warning">
              <i class="bi bi-exclamation-triangle me-2"></i>
              <strong>Ops!</strong> Não foi possível consultar os horários disponíveis. 
              <button type="button" class="btn btn-link p-0" onclick="consultarDisponibilidade()">Tentar novamente</button>
            </div>
          </div>
        </div>
        
        <!-- ETAPA 5: RESULTADO FINAL -->
        <div class="form-step" id="step-5">
          <div class="text-center">
            <h4 class="mb-4 text-primary">Agendamento confirmado!</h4>
          </div>
          
          <div class="confirmation-card">
            <div class="text-center mb-4">
              <i class="bi bi-check-circle-fill" style="font-size: 3rem; color: #0d47a1;"></i>
              <h5 class="mt-2" style="color: #0d47a1;">Consultoria agendada com sucesso!</h5>
            </div>
            
            <div class="confirmation-item">
              <span class="confirmation-label">Consultor responsável:</span>
              <span class="confirmation-value" id="result-consultor"><strong>Carregando...</strong></span>
            </div>
            
            <div class="confirmation-item">
              <span class="confirmation-label">Data e hora:</span>
              <span class="confirmation-value" id="result-data-hora"><strong id="confirm-data-hora"></strong></span>
            </div>
            
            <div class="confirmation-item">
              <span class="confirmation-label">Tipo de consultoria:</span>
              <span class="confirmation-value" id="result-tipo"><strong id="confirm-tipo-final"></strong></span>
            </div>
            
            <div class="confirmation-item">
              <span class="confirmation-label">Local:</span>
              <span class="confirmation-value" id="result-local"><strong id="confirm-local-final"></strong></span>
            </div>
            
            <div class="confirmation-item">
              <span class="confirmation-label">Produto de interesse:</span>
              <span class="confirmation-value" id="result-produto"><strong id="confirm-produto-final"></strong></span>
            </div>
          </div>
          
          <div class="info-box">
            <i class="bi bi-whatsapp me-2"></i>
            <strong>Próximos passos:</strong> Você receberá uma mensagem no WhatsApp confirmando as informações do agendamento.
          </div>
          
          <div class="text-center mt-4">
            <a href="https://bil.com.br" class="btn btn-primary btn-lg">
              <i class="bi bi-house-fill me-2"></i>
              Voltar ao início
            </a>
          </div>
        </div>
        
        <!-- Navigation Buttons (não aparecem na etapa 5) -->
        <div class="step-navigation" id="navigation-buttons">
          <button type="button" class="btn btn-outline-secondary btn-step" id="prevBtn" onclick="changeStep(-1)" style="display: none;">
            <i class="bi bi-arrow-left me-1"></i> Anterior
          </button>
          
          <div class="ms-auto">
            <button type="button" class="btn btn-primary btn-step" id="nextBtn" onclick="changeStep(1)">
              Próximo <i class="bi bi-arrow-right ms-1"></i>
            </button>
            
            <button type="submit" class="btn btn-primary btn-step" id="submitBtn" style="display: none;">
              <span id="submit-text">
                <i class="bi bi-calendar-check me-1"></i> Agendar consultoria
              </span>
              <div class="spinner-border text-light" role="status" style="display: none; width: 1rem; height: 1rem;">
                <span class="visually-hidden">Carregando...</span>
              </div>
            </button>
          </div>
        </div>
        
        <!-- Hidden Fields -->
        <input type="hidden" name="dataConsultoria" id="dataConsultoria">
        <input type="hidden" name="loadDate" value="1">
        
        <!-- ===== NOVOS CAMPOS HIDDEN PARA UTMs ===== -->
        <input type="hidden" name="utm_source" id="utm_source">
        <input type="hidden" name="utm_medium" id="utm_medium">
        <input type="hidden" name="utm_campaign" id="utm_campaign">
        <input type="hidden" name="utm_term" id="utm_term">
        <input type="hidden" name="utm_content" id="utm_content">
        
        <!-- Mensagem de obrigatórios (não aparece na etapa 5) -->
        <div class="mt-3 text-red" id="campos-obrigatorios">
          <small><em>(*) <strong>Campos obrigatórios</strong></em></small>
        </div>
      </form>
    </div>
  </section>

  <!-- Footer -->
  <footer class="bg-dark text-light py-4">
    <div class="container text-center">
      <div>
        <a href="#" class="text-light footer-icon"><i class="bi bi-facebook rounded-circle"></i></a>
        <a href="#" class="text-light footer-icon"><i class="bi bi-instagram rounded-circle"></i></a>
        <a href="https://wa.me/551135958200" class="text-light footer-icon"><i class="bi bi-whatsapp rounded-circle"></i></a>
        <a href="#" class="text-light footer-icon"><i class="bi bi-youtube rounded-circle"></i></a>
      </div>
      <hr class="my-4">
      <div class="row justify-content-center">
        <div class="col-md-8">
          <p class="footer-text">Intercâmbios, High School e Cursos no exterior – BIL Intercâmbios</p>
          <p class="footer-text">Rua Fernando Falcão, 1111 - 14º andar - Mooca - São Paulo - SP</p>
          <p class="footer-text">Atendimento: <a href="https://wa.me/551135958200" class="text-light footer-text">(11) 3595-8200</a></p>
        </div>
      </div>
      <div class="text-center mt-4">
        <p class="footer-text">&copy; 2024 BIL intercâmbios. Todos os direitos reservados.</p>
      </div>
    </div>
  </footer>

  <!-- Scripts -->
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery.mask/1.14.16/jquery.mask.min.js"></script>
  
  <script>
    // ===== FUNÇÕES UTM - CAPTURA E SANITIZAÇÃO =====
    
    /**
     * Extrai parâmetro da URL
     */
    function getUrlParameter(name) {
      const urlParams = new URLSearchParams(window.location.search);
      return urlParams.get(name);
    }
    
    /**
     * Sanitiza valor do UTM
     * - Decodifica URL encoding
     * - Remove caracteres perigosos (anti-injection)
     * - Limita a 150 caracteres
     * - Retorna "não informado" se vazio
     */
    function sanitizeUTM(value) {
      if (!value || value.trim() === '') {
        return "não informado";
      }
      
      try {
        // 1. Decodificar URL encoding
        let decoded = decodeURIComponent(value);
        
        // 2. Remover caracteres perigosos para injection
        // Remove: < > & ; " ' ` ( ) { } [ ] = + \ | 
        decoded = decoded.replace(/[<>&;"'`(){}[\]=+\\|]/g, '');
        
        // 3. Remover sequências SQL perigosas
        decoded = decoded.replace(/--/g, '');
        decoded = decoded.replace(/\/\*/g, '');
        decoded = decoded.replace(/\*\//g, '');
        
        // 4. Limitar tamanho a 150 caracteres
        decoded = decoded.substring(0, 150);
        
        // 5. Trim espaços em branco
        decoded = decoded.trim();
        
        // 6. Se ficou vazio após sanitização, retornar fallback
        return decoded || "não informado";
        
      } catch (e) {
        // Se houver erro na decodificação, logar e retornar fallback
        console.error('Erro ao sanitizar UTM:', e);
        return "não informado";
      }
    }
    
    /**
     * Captura e armazena UTMs nos campos hidden
     */
    function captureUTMs() {
      console.log("🎯 Capturando parâmetros UTM da URL...");
      
      // Capturar todos os 5 UTMs
      const utms = {
        utm_source: getUrlParameter('utm_source'),
        utm_medium: getUrlParameter('utm_medium'),
        utm_campaign: getUrlParameter('utm_campaign'),
        utm_term: getUrlParameter('utm_term'),
        utm_content: getUrlParameter('utm_content')
      };
      
      // Log dos valores brutos
      console.log("📋 UTMs brutos da URL:", utms);
      
      // Sanitizar e armazenar em campos hidden
      Object.keys(utms).forEach(function(key) {
        const sanitizedValue = sanitizeUTM(utms[key]);
        $('#' + key).val(sanitizedValue);
        console.log(`✅ ${key}: "${sanitizedValue}"`);
      });
      
      console.log("✅ UTMs capturados e armazenados nos campos hidden");
    }
    
    // ===== FIM FUNÇÕES UTM =====
    
    // Variáveis globais
    let currentStep = 1;
    let totalSteps = 5;
    let diasDisponiveis = [];
    let isViajante = true;
    
    $(document).ready(function() {
      console.log("🚀 Inicializando formulário de 5 etapas...");
      
      // ===== CAPTURAR UTMs LOGO NO INÍCIO =====
      captureUTMs();
      
      // Máscaras de input
      $('#telefone').mask('(00) 00000-0000');
      $('#dataNascimento').mask('00/00/0000');
      $('#dataNascimentoViajante').mask('00/00/0000');
      
      // Inicializar
      updateProgressBar();
      updateButtons();
      setupEventListeners();
      
      console.log("✅ Formulário inicializado com sucesso!");
    });
    
    // Event listeners
    function setupEventListeners() {
      // Mudança tipo de consultoria
      $('input[name="tipoAgendamento"]').change(function() {
        updateConsultoriaInfo();
      });
      
      // Mudança "viagem é para"
      $('input[name="tipoContato"]').change(function() {
        isViajante = $(this).val() === 'viajante';
        updateFluxoEtapas();
      });
      
      // Mudança parentesco
      $('#parentesco').change(function() {
        if ($(this).val() === 'Outro') {
          $('#campoParentescoOutro').addClass('ativo');
          $('#parentescoOutro').attr('required', true);
        } else {
          $('#campoParentescoOutro').removeClass('ativo');
          $('#parentescoOutro').removeAttr('required').val('');
        }
      });
      
      // Validação telefone
      $('#telefone').on('blur', function() {
        const phone = $(this).val().replace(/[^0-9]/g, '');
        if (phone.length > 0 && phone.length < 11) {
          alert('Número de telefone deve ter pelo menos 11 dígitos');
          $(this).addClass('is-invalid');
        } else if (phone.length >= 11) {
          $(this).removeClass('is-invalid').addClass('is-valid');
        } else {
          $(this).removeClass('is-invalid is-valid');
        }
      });
      
      // Validação data de nascimento
      $('#dataNascimento, #dataNascimentoViajante').on('blur', function() {
        validateDataNascimento($(this));
      });
      
      // Seleção de dia
      $('#diaConsultoria').change(function() {
        const selectedIndex = this.selectedIndex - 1;
        const horarioSelect = $('#horaConsultoria');
        horarioSelect.html('<option value="" disabled selected>Selecione um horário</option>');

        if (selectedIndex >= 0 && selectedIndex < diasDisponiveis.length) {
          const diaData = diasDisponiveis[selectedIndex];
          $('#dataConsultoria').val(diaData.dataConsultoria);

          if (diaData.horariosDisponiveis && diaData.horariosDisponiveis.length > 0) {
            diaData.horariosDisponiveis.forEach(function(horario) {
              if (horario.trim()) {
                horarioSelect.append('<option value="' + horario + '">' + horario + '</option>');
              }
            });
          } else {
            horarioSelect.append('<option value="" disabled>Nenhum horário disponível</option>');
          }
        }
      });
      
      // Submit form via AJAX
      $('#formAgendamento').on('submit', function(e) {
        e.preventDefault();
        
        if ($('#submitBtn').prop('disabled')) {
          console.log("⚠️ Submit já em andamento, ignorando...");
          return false;
        }
        
        if (validateCurrentStep()) {
          console.log("📤 Enviando agendamento via AJAX...");
          
          $('#submitBtn').prop('disabled', true);
          $('#formAgendamento input, #formAgendamento select, #formAgendamento button').prop('disabled', true);
          
          $('#horarios-content, #horarios-error').hide();
          $('#agendamento-loading').show();
          $('#campos-obrigatorios').hide();
          
          const tipoContato = $('input[name="tipoContato"]:checked').val();
          const tipoAgendamento = $('input[name="tipoAgendamento"]:checked').val();
          
          let sexoViajante, dataNascimentoViajante, nomeViajanteFinal;
          if (tipoContato === 'viajante') {
            sexoViajante = $('#sexo').val();
            dataNascimentoViajante = $('#dataNascimento').val();
            nomeViajanteFinal = $('#nome').val();
          } else {
            sexoViajante = $('#sexoViajante').val();
            dataNascimentoViajante = $('#dataNascimentoViajante').val();
            nomeViajanteFinal = $('#nomeViajante').val();
          }
          
          const dadosAgendamento = {
            nome: $('#nome').val(),
            email: $('#email').val(),
            telefone: $('#telefone').val(),
            tipoContato: tipoContato,
            parentesco: $('#parentesco').val(),
            parentescoOutro: $('#parentescoOutro').val(),
            nomeViajante: nomeViajanteFinal,
            sexo: sexoViajante,
            dataNascimento: dataNascimentoViajante,
            tipoAgendamento: tipoAgendamento,
            opcaoInteresse: $('#opcaoInteresse').val(),
            diaConsultoria: $('#diaConsultoria').val(),
            dataConsultoria: $('#dataConsultoria').val(),
            horaConsultoria: $('#horaConsultoria').val(),
            whatsapp: $('#whatsapp').is(':checked') ? '1' : '0',
            timestamp: Date.now(),
            // ===== INCLUIR UTMs NO PAYLOAD =====
            utm_source: $('#utm_source').val(),
            utm_medium: $('#utm_medium').val(),
            utm_campaign: $('#utm_campaign').val(),
            utm_term: $('#utm_term').val(),
            utm_content: $('#utm_content').val()
          };
          
          console.log("📋 Dados do agendamento (com UTMs):", dadosAgendamento);
          
          $.ajax({
            url: window.location.href,
            method: 'POST',
            data: dadosAgendamento,
            dataType: 'json',
            timeout: 60000,
            beforeSend: function(xhr) {
              xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            },
            success: function(response) {
              console.log("✅ Agendamento confirmado:", response);
              showResultadoComDados(response);
            },
            error: function(xhr, status, error) {
              console.error("❌ Erro no agendamento:", status, error);
              reabilitarFormulario();
              
              if (xhr.responseText && xhr.responseText.includes('success=')) {
                showResultadoComDados({
                  success: true,
                  nomeConsultor: "Consultor BIL",
                  primeiroNomeConsultor: "Consultor"
                });
              } else {
                mostrarErroAgendamento('Erro ao processar agendamento. Tente novamente.');
              }
            }
          });
        }
      });
    
    function reabilitarFormulario() {
      $('#submitBtn').prop('disabled', false);
      $('#formAgendamento input, #formAgendamento select, #formAgendamento button').prop('disabled', false);
      $('#agendamento-loading').hide();
      $('#horarios-content').show();
      $('#campos-obrigatorios').show();
    }
    }
    
    function validateDataNascimento($input) {
      const date = $input.val();
      if (!date || date.length < 10) return;
      
      const dateArray = date.split('/');
      if (dateArray.length !== 3 || dateArray[2].length < 4) {
        alert('Data de nascimento inválida');
        $input.addClass('is-invalid').val('');
        return;
      }
      
      const dateObj = new Date(dateArray[2] + '-' + dateArray[1] + '-' + dateArray[0]);
      if (dateObj.toString() === 'Invalid Date' || dateObj > new Date() || dateObj < new Date('1920-01-01')) {
        alert('Data de nascimento inválida');
        $input.addClass('is-invalid').val('');
      } else {
        $input.removeClass('is-invalid').addClass('is-valid');
      }
    }
    
    function updateFluxoEtapas() {
      if (isViajante) {
        $('#campos-viajante-step2').addClass('ativo');
        $('#sexo, #dataNascimento').attr('required', true);
        $('#campoParentesco, #campoParentescoOutro').removeClass('ativo');
        $('#parentesco, #parentescoOutro').removeAttr('required');
        $('#titulo-step-2').text('Seus dados');
        $('#label-nome').html('Seu nome <span class="text-red">*</span>');
      } else {
        $('#campos-viajante-step2').removeClass('ativo');
        $('#sexo, #dataNascimento').removeAttr('required');
        $('#campoParentesco').addClass('ativo');
        $('#parentesco').attr('required', true);
        $('#titulo-step-2').text('Dados do solicitante');
        $('#label-nome').html('Seu nome <span class="text-red">*</span>');
      }
    }
    
    function changeStep(direction) {
      const nextStep = calculateNextStep(currentStep, direction);
      
      if (direction > 0 && !validateCurrentStep()) {
        return false;
      }
      
      if (nextStep < 1 || nextStep > totalSteps) {
        return false;
      }
      
      if (nextStep === 4) {
        consultarDisponibilidade();
      }
      
      currentStep = nextStep;
      showStep(currentStep);
    }
    
    function calculateNextStep(current, direction) {
      if (isViajante && current === 2 && direction > 0) {
        return 4;
      } else if (isViajante && current === 4 && direction < 0) {
        return 2;
      }
      return current + direction;
    }
    
    function showStep(step) {
      $('.form-step').removeClass('active');
      $(`#step-${step}`).addClass('active');
      updateProgressBar();
      updateButtons();
      console.log(`🔍 Navegando para etapa ${step}`);
    }
    
    function updateProgressBar() {
      $('.step').removeClass('active completed hidden');
      
      const allSteps = [1, 2, 3, 4, 5];
      
      allSteps.forEach(function(stepNum, index) {
        const stepEl = $(`.step[data-step="${stepNum}"]`);
        
        if (stepNum < currentStep) {
          stepEl.addClass('completed').text('');
        } else if (stepNum === currentStep) {
          stepEl.addClass('active').text(index + 1);
        } else {
          stepEl.text(index + 1);
        }
        
        if (isViajante && currentStep >= 4 && stepNum === 3) {
          stepEl.addClass('completed').text('');
        }
      });
      
      let progressSteps;
      if (isViajante) {
        progressSteps = currentStep === 4 ? 3 : currentStep === 5 ? 4 : currentStep;
        progressSteps = Math.min(progressSteps, 4);
      } else {
        progressSteps = currentStep;
      }
      
      const totalProgressSteps = isViajante ? 4 : 5;
      const progress = ((progressSteps - 1) / (totalProgressSteps - 1)) * 100;
      $('#progress-fill').css('width', progress + '%');
    }
    
    function updateButtons() {
      const prevBtn = $('#prevBtn');
      const nextBtn = $('#nextBtn');
      const submitBtn = $('#submitBtn');
      const navigationDiv = $('#navigation-buttons');
      const camposObrigatorios = $('#campos-obrigatorios');
      
      if (currentStep === 5) {
        navigationDiv.hide();
        camposObrigatorios.hide();
        return;
      }
      
      navigationDiv.show();
      
      if (currentStep === 4) {
        if ($('#horarios-content').is(':visible')) {
          camposObrigatorios.show();
        } else {
          camposObrigatorios.hide();
        }
      } else {
        camposObrigatorios.show();
      }
      
      if (currentStep === 1) {
        prevBtn.hide();
      } else {
        prevBtn.show();
      }
      
      if (currentStep === 4) {
        nextBtn.hide();
        submitBtn.show();
      } else {
        nextBtn.show();
        submitBtn.hide();
      }
    }
    
    function validateCurrentStep() {
      let isValid = true;
      
      switch (currentStep) {
        case 1:
          if (!$('input[name="tipoAgendamento"]:checked').val()) {
            alert('Por favor, selecione como deseja a consultoria.');
            isValid = false;
          } else if (!$('#opcaoInteresse').val()) {
            alert('Por favor, selecione o produto de interesse.');
            isValid = false;
          } else if (!$('input[name="tipoContato"]:checked').val()) {
            alert('Por favor, informe para quem é a viagem.');
            isValid = false;
          }
          break;
          
        case 2:
          const requiredFields2 = ['nome', 'email', 'telefone'];
          
          for (let field of requiredFields2) {
            if (!$(`#${field}`).val()) {
              alert('Por favor, preencha todos os campos obrigatórios.');
              isValid = false;
              break;
            }
          }
          
          if (isValid) {
            const phone = $('#telefone').val().replace(/[^0-9]/g, '');
            if (phone.length < 11) {
              alert('Telefone deve ter pelo menos 11 dígitos.');
              isValid = false;
            }
          }
          
          if (isValid && !isViajante) {
            if (!$('#parentesco').val()) {
              alert('Por favor, informe o parentesco.');
              isValid = false;
            } else if ($('#parentesco').val() === 'Outro' && !$('#parentescoOutro').val()) {
              alert('Por favor, especifique o parentesco.');
              isValid = false;
            }
          } else if (isValid && isViajante) {
            if (!$('#sexo').val() || !$('#dataNascimento').val()) {
              alert('Por favor, preencha seu sexo e data de nascimento.');
              isValid = false;
            }
          }
          break;
          
        case 3:
          if (!$('#nomeViajante').val() || !$('#sexoViajante').val() || !$('#dataNascimentoViajante').val()) {
            alert('Por favor, preencha todos os dados do viajante.');
            isValid = false;
          }
          break;
          
        case 4:
          if (!$('#diaConsultoria').val()) {
            alert('Por favor, selecione um dia para a consultoria.');
            isValid = false;
          } else if (!$('#horaConsultoria').val()) {
            alert('Por favor, selecione um horário para a consultoria.');
            isValid = false;
          }
          break;
      }
      
      return isValid;
    }
    
    function updateConsultoriaInfo() {
      const tipo = $('input[name="tipoAgendamento"]:checked').val();
      const infoBox = $('#info-consultoria');
      const infoText = $('#info-consultoria-text');
      
      if (tipo === 'online') {
        infoText.html('<strong>Consultoria por telefone:</strong> Você receberá nossa ligação telefônica no dia e hora que escolher.');
        infoBox.show();
      } else if (tipo === 'presencial') {
        infoText.html('<strong>Consultoria presencial:</strong> O atendimento é realizado em nossa loja na Rua Fernando Falcão 1111 – 14º andar – Mooca – São Paulo – SP.');
        infoBox.show();
      } else {
        infoBox.hide();
      }
    }
    
    function consultarDisponibilidade() {
      console.log("🔍 Consultando disponibilidade via AJAX...");
      
      $('#horarios-loading').show();
      $('#horarios-content, #horarios-error').hide();
      $('#campos-obrigatorios').hide();
      
      startCountdownHorarios(30);
      
      const tipoContato = $('input[name="tipoContato"]:checked').val();
      
      let dataNascimento;
      if (tipoContato === 'viajante') {
        dataNascimento = $('#dataNascimento').val();
      } else {
        dataNascimento = $('#dataNascimentoViajante').val();
      }
      
      const dadosConsulta = {
        action: 'consultar_disponibilidade',
        tipoAgendamento: $('input[name="tipoAgendamento"]:checked').val(),
        opcaoInteresse: $('#opcaoInteresse').val(),
        dataNascimento: dataNascimento,
        telefone: $('#telefone').val(),
        nome: $('#nome').val(),
        tipoContato: tipoContato,
        email: $('#email').val()
      };
      
      console.log("📤 Enviando dados:", dadosConsulta);
      
      $.ajax({
        url: window.location.href,
        method: 'POST',
        data: dadosConsulta,
        dataType: 'json',
        timeout: 45000,
        beforeSend: function(xhr) {
          xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        },
        success: function(response) {
          console.log("📥 Resposta recebida:", response);
          
          stopCountdownHorarios();
          
          if (response.success && response.dias) {
            diasDisponiveis = response.dias;
            
            const diaSelect = $('#diaConsultoria');
            diaSelect.html('<option value="" disabled selected>Selecione um dia</option>');
            
            diasDisponiveis.forEach(function(dia) {
              diaSelect.append(`<option value="${dia.diaConsultoria}" data-data="${dia.dataConsultoria}">${dia.diaConsultoria}</option>`);
            });
            
            $('#horarios-loading').hide();
            $('#horarios-content').show();
            $('#campos-obrigatorios').show();
            
            console.log("✅ Horários carregados:", diasDisponiveis.length, "dias disponíveis");
          } else {
            console.error("❌ Erro na resposta:", response.error);
            mostrarErroDisponibilidade(response.error || 'Erro desconhecido');
          }
        },
        error: function(xhr, status, error) {
          console.error("❌ Erro AJAX:", status, error);
          console.error("❌ Resposta do servidor:", xhr.responseText);
          
          stopCountdownHorarios();
          
          let mensagemErro = 'Erro na conexão. Tente novamente.';
          if (status === 'timeout') {
            mensagemErro = 'Consulta demorou muito. Tente novamente.';
          } else if (status === 'parsererror') {
            mensagemErro = 'Erro no servidor. Verifique a configuração PHP.';
            console.error("❌ O servidor retornou HTML em vez de JSON. Verifique se o handler AJAX está funcionando.");
          }
          
          mostrarErroDisponibilidade(mensagemErro);
        }
      });
    }
    
    function mostrarErroDisponibilidade(mensagem) {
      $('#horarios-loading').hide();
      $('#horarios-content').hide();
      $('#horarios-error').show();
      $('#horarios-error .alert').html(`
        <i class="bi bi-exclamation-triangle me-2"></i>
        <strong>Ops!</strong> ${mensagem}
        <button type="button" class="btn btn-link p-0" onclick="consultarDisponibilidade()">Tentar novamente</button>
      `);
    }
    
    function showResultadoComDados(dadosWebhook) {
      console.log("🎉 Exibindo resultado com dados:", dadosWebhook);
      
      const nomeConsultor = dadosWebhook.nomeConsultor || dadosWebhook.primeiroNomeConsultor || "Consultor BIL";
      
      $('#result-consultor').html(`<strong>${nomeConsultor}</strong>`);
      
      const dataHora = $('#diaConsultoria').val() + ' às ' + $('#horaConsultoria').val();
      $('#result-data-hora, #confirm-data-hora').html(`<strong>${dataHora}</strong>`);
      
      const tipoAgendamento = $('input[name="tipoAgendamento"]:checked').val();
      const tipoTexto = tipoAgendamento === 'online' ? 'Via telefone' : 'Presencial SP';
      $('#result-tipo, #confirm-tipo-final').html(`<strong>${tipoTexto}</strong>`);
      
      let localTexto = '';
      if (tipoAgendamento === 'online') {
        localTexto = 'Você receberá nossa ligação telefônica no horário agendado';
      } else {
        localTexto = 'Rua Fernando Falcão, 1111 - 14º andar - Mooca - São Paulo - SP';
      }
      $('#result-local, #confirm-local-final').html(`<strong>${localTexto}</strong>`);
      
      $('#result-produto, #confirm-produto-final').html(`<strong>${$('#opcaoInteresse option:selected').text()}</strong>`);
      
      $('#agendamento-loading').hide();
      
      currentStep = 5;
      showStep(5);
      
      console.log("🎉 Resultado exibido com sucesso!");
    }
    
    function mostrarErroAgendamento(mensagem) {
      $('#agendamento-loading').hide();
      $('#horarios-content').show();
      $('#campos-obrigatorios').show();
      $('#submitBtn').prop('disabled', false);
      
      alert('Erro no agendamento: ' + mensagem);
      
      console.error("❌ Erro no agendamento:", mensagem);
    }
    
    function showResultado() {
      showResultadoComDados({
        nomeConsultor: "Consultor BIL",
        primeiroNomeConsultor: "Consultor",
        success: true
      });
    }
    
    let countdownIntervalHorarios;
    let countdownActiveHorarios = false;
    
    function startCountdownHorarios(seconds = 30) {
      if (countdownActiveHorarios) return;
      
      countdownActiveHorarios = true;
      let timeLeft = seconds;
      const timerElement = document.getElementById('countdown-timer-horarios');
      
      if (timerElement) {
        timerElement.textContent = timeLeft;
      }
      
      countdownIntervalHorarios = setInterval(function() {
        timeLeft--;
        
        if (timerElement) {
          timerElement.textContent = timeLeft;
          
          if (timeLeft <= 5) {
            timerElement.style.color = '#dc3545';
          } else if (timeLeft <= 10) {
            timerElement.style.color = '#fd7e14';
          } else {
            timerElement.style.color = '#6c757d';
          }
        }
        
        if (timeLeft <= 0) {
          stopCountdownHorarios();
        }
      }, 1000);
    }
    
    function stopCountdownHorarios() {
      if (countdownIntervalHorarios) {
        clearInterval(countdownIntervalHorarios);
        countdownIntervalHorarios = null;
      }
      countdownActiveHorarios = false;
      
      const timerElement = document.getElementById('countdown-timer-horarios');
      if (timerElement) {
        timerElement.style.color = '#6c757d';
        timerElement.textContent = '30';
      }
    }
  </script>
</body>
</html>