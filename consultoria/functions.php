<?php
require __DIR__ . '/conf.php';

/**
 * Gera um ID único para a solicitação
 * @param string $telefone
 * @return string
 */
function gerarIdSolicitacao($telefone) {
    $telefone = preg_replace('/[^0-9]/', '', $telefone);
    $timestamp = time();
    return $telefone . '_' . $timestamp;
}

/**
 * Converte data do formato dd/mm/yyyy para dd-mm-yyyy
 * @param string $data
 * @return string
 */
function formatarDataParaWebhook($data) {
    if (empty($data)) return '';
    
    $partes = explode('/', $data);
    if (count($partes) === 3) {
        return $partes[0] . '-' . $partes[1] . '-' . $partes[2];
    }
    
    return $data;
}

/**
 * Converte data do formato dd/mm/yyyy para yyyy-mm-dd (compatível com JavaScript Date)
 * @param string $data
 * @return string
 */
function formatarDataParaScript($data) {
    if (empty($data)) return '';
    
    $partes = explode('/', $data);
    if (count($partes) === 3) {
        return $partes[2] . '-' . $partes[1] . '-' . $partes[0]; // yyyy-mm-dd
    }
    
    return $data;
}

/**
 * ===== NOVA FUNÇÃO: SANITIZAR UTM =====
 * Sanitiza valores UTM recebidos do formulário
 * - Remove caracteres perigosos (anti-injection)
 * - Limita a 150 caracteres
 * - Retorna "não informado" se vazio
 * 
 * @param string $value
 * @return string
 */
function sanitizarUTM($value) {
    // Se vazio, retornar fallback
    if (empty($value) || trim($value) === '') {
        return "não informado";
    }
    
    // 1. Decodificar URL encoding (se vier encodado)
    $decoded = urldecode($value);
    
    // 2. Remover caracteres perigosos para SQL/XSS injection
    // Remove: < > & ; " ' ` ( ) { } [ ] = + \ |
    $decoded = preg_replace('/[<>&;"\'`(){}[\]=+\\\\|]/', '', $decoded);
    
    // 3. Remover sequências SQL perigosas
    $decoded = str_replace('--', '', $decoded);
    $decoded = str_replace('/*', '', $decoded);
    $decoded = str_replace('*/', '', $decoded);
    
    // 4. Limitar tamanho a 150 caracteres
    $decoded = substr($decoded, 0, 150);
    
    // 5. Trim espaços em branco
    $decoded = trim($decoded);
    
    // 6. Se ficou vazio após sanitização, retornar fallback
    if (empty($decoded)) {
        return "não informado";
    }
    
    return $decoded;
}

/**
 * Chama o webhook para consultar disponibilidade
 * @param array $dados
 * @return array|false
 */
function consultarDisponibilidade($dados) {
    error_log("=== WEBHOOK DISPONIBILIDADE ===");
    $url = 'https://n8n.bil.com.br/webhook/vendas/consultoria/disponibilidade';
    
    $payload = [
        'origemSolicitacao' => 'website',
        'tipoContato' => 'Cliente',
        'idSolicitacao' => $dados['idSolicitacao'],
        'tipoConsultoria' => $dados['tipoConsultoria'],
        'produto' => $dados['produto'],
        'dt_nasc' => $dados['dt_nasc']
    ];
    
    error_log("URL: $url");
    error_log("Payload: " . json_encode($payload));
    
    $resultado = chamarWebhook($url, $payload, 60);
    
    error_log("Resultado disponibilidade: " . print_r($resultado, true));
    error_log("=== FIM WEBHOOK DISPONIBILIDADE ===");
    
    return $resultado;
}

/**
 * Chama o webhook para confirmar agendamento
 * @param array $dados
 * @return array|false
 */
function confirmarAgendamento($dados) {
    error_log("=== WEBHOOK CONFIRMACAO COM UTMs ===");
    $url = 'https://n8n.bil.com.br/webhook/consultoria/lead';
    
    // Debug dos UTMs recebidos
    error_log("📊 UTMs recebidos:");
    error_log("- utm_source: " . ($dados['utm_source'] ?? 'não definido'));
    error_log("- utm_medium: " . ($dados['utm_medium'] ?? 'não definido'));
    error_log("- utm_campaign: " . ($dados['utm_campaign'] ?? 'não definido'));
    error_log("- utm_term: " . ($dados['utm_term'] ?? 'não definido'));
    error_log("- utm_content: " . ($dados['utm_content'] ?? 'não definido'));
    
    error_log("🔍 CAMPOS CRÍTICOS A VERIFICAR:");
    error_log("- canalOrigem recebido: " . $dados['canalOrigem']);
    error_log("- qualificacao recebida: " . $dados['qualificacao']);
    
    $session_id = sprintf(
        '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
        mt_rand(0, 0xffff), mt_rand(0, 0xffff),
        mt_rand(0, 0xffff),
        mt_rand(0, 0x0fff) | 0x4000,
        mt_rand(0, 0x3fff) | 0x8000,
        mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
    );
    
    $payload = [
        'sessionId' => $session_id,
        'tipoContato' => 'Cliente',
        'queroContrato' => false,
        'canalOrigem' => $dados['canalOrigem'],
        'origemPlataforma' => 'form website',
        'linkChat' => '',
        'qualificacao' => $dados['qualificacao'],
        'parentesco' => $dados['parentesco'],
        'nome' => $dados['nome'],
        'email' => $dados['email'],
        'telefone' => $dados['telefone'],
        'nomeViajante' => $dados['nomeViajante'],
        'dataNascimento' => $dados['dataNascimento'],
        'sexo' => $dados['sexo'],
        'querConsultoria' => 'Sim',
        'produtoInteresse' => $dados['produtoInteresse'],
        'tipoAtendimento' => $dados['tipoAtendimento'],
        'modalidade' => $dados['modalidade'],
        'dataHoraConsultoria' => $dados['dataHoraConsultoria'],
        'dataConsultoriaFormatada' => $dados['dataConsultoriaFormatada'],
        'diaConsultoria' => $dados['diaConsultoria'],
        'dataConsultoria' => $dados['dataConsultoria'],
        'horaConsultoria' => $dados['horaConsultoria'],
        'timestamp' => $dados['timestamp'],
        // ===== NOVOS CAMPOS UTM =====
        'utm_source' => $dados['utm_source'] ?? 'não informado',
        'utm_medium' => $dados['utm_medium'] ?? 'não informado',
        'utm_campaign' => $dados['utm_campaign'] ?? 'não informado',
        'utm_term' => $dados['utm_term'] ?? 'não informado',
        'utm_content' => $dados['utm_content'] ?? 'não informado'
    ];
    
    error_log("✅ PAYLOAD FINAL COM UTMs:");
    error_log("- canalOrigem no payload: " . $payload['canalOrigem']);
    error_log("- qualificacao no payload: " . $payload['qualificacao']);
    error_log("- utm_source no payload: " . $payload['utm_source']);
    error_log("- utm_medium no payload: " . $payload['utm_medium']);
    error_log("URL: $url");
    
    // Tentar primeiro com timeout de 30 segundos
    $resultado = chamarWebhook($url, $payload, 30);
    
    if (!$resultado) {
        error_log("PRIMEIRA TENTATIVA FALHOU - Tentando novamente com timeout de 60s");
        $resultado = chamarWebhook($url, $payload, 60);
    }
    
    error_log("Resultado confirmação final: " . print_r($resultado, true));
    error_log("=== FIM WEBHOOK CONFIRMACAO COM UTMs ===");
    
    return $resultado;
}

/**
 * Executa chamada HTTP para webhook
 * @param string $url
 * @param array $payload
 * @param int $timeout
 * @return array|false
 */
function chamarWebhook($url, $payload, $timeout = 30) {
    error_log("=== EXECUTANDO WEBHOOK ===");
    error_log("URL: $url");
    error_log("Payload: " . json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    error_log("Timeout: $timeout");
    
    $ch = curl_init();
    
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json; charset=utf-8',
        'Authorization: ' . webhookAuthToken
    ]);
    
    error_log("Headers enviados:");
    error_log("- Content-Type: application/json; charset=utf-8");
    error_log("- Authorization: " . webhookAuthToken);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    
    error_log("HTTP Code: $httpCode");
    error_log("Response: " . ($response ?: 'null'));
    
    if ($curlError) {
        error_log('Erro cURL: ' . $curlError);
        curl_close($ch);
        return false;
    }
    
    curl_close($ch);
    
    if ($httpCode !== 200) {
        error_log("Erro HTTP $httpCode na chamada do webhook: $url");
        return false;
    }
    
    $data = json_decode($response, true);
    
    if (json_last_error() !== JSON_ERROR_NONE) {
        error_log('Erro ao decodificar JSON: ' . json_last_error_msg());
        error_log('Response raw: ' . $response);
        return false;
    }
    
    error_log("Dados decodificados: " . print_r($data, true));
    error_log("=== FIM EXECUCAO WEBHOOK ===");
    
    return $data;
}

/**
 * Mapeia tipo de agendamento para dados do webhook
 * @param string $tipoAgendamento
 * @return array
 */
function mapearTipoAgendamento($tipoAgendamento) {
    if ($tipoAgendamento === 'presencial') {
        return [
            'tipoConsultoria' => 'Loja',
            'canalOrigem' => 'Form Website (LOJA)',
            'modalidade' => 'Loja SP [1º Atendimento]',
            'tipoAtendimento' => 'Loja'
        ];
    } else { // online
        return [
            'tipoConsultoria' => 'Telefone',
            'canalOrigem' => 'Form Website (TEL)',
            'modalidade' => 'Telefone',
            'tipoAtendimento' => 'Telefone'
        ];
    }
}

/**
 * Mapeia tipo de contato para dados do webhook
 * @param string $tipoContato
 * @param string $parentesco
 * @return array
 */
function mapearTipoContato($tipoContato, $parentesco = '') {
    if ($tipoContato === 'viajante') {
        return [
            'qualificacao' => 'O viajante',
            'parentesco' => 'O viajante'
        ];
    } else { // terceiro
        return [
            'qualificacao' => 'Pai, mãe, responsável ou terceiros',
            'parentesco' => $parentesco
        ];
    }
}

/**
 * Formata data e hora para ISO 8601
 * @param string $data formato dd/mm/yyyy
 * @param string $hora formato HH:mm
 * @return string
 */
function formatarDataHoraISO($data, $hora) {
    $partes = explode('/', $data);
    if (count($partes) === 3) {
        $dataISO = $partes[2] . '-' . $partes[1] . '-' . $partes[0];
        return $dataISO . 'T' . $hora . ':00-03:00';
    }
    
    return '';
}

/**
 * Formata data e hora de forma legível
 * @param string $diaConsultoria
 * @param string $hora
 * @return string
 */
function formatarDataConsultoriaLegivel($diaConsultoria, $hora) {
    return $diaConsultoria . ' às ' . $hora;
}

/**
 * Capitaliza corretamente o sexo
 * @param string $sexo
 * @return string
 */
function formatarSexo($sexo) {
    return ucfirst(strtolower($sexo));
}

/**
 * Mapeia produto de interesse para formato esperado
 * @param string $opcaoInteresse
 * @return string
 */
function mapearProdutoInteresse($opcaoInteresse) {
    $mapeamento = [
        'grupos_com_guias' => 'Grupos com Guias',
        'idiomas' => 'Idiomas',
        'idiomas_trabalhos' => 'Idiomas e trabalhos',
        'ensino_medio' => 'Ensino Médio',
        'universidade' => 'Universidade/Facul',
        'baby_sitter' => 'Baby Sitter',
        'nenhuma' => 'Nenhuma das Opções',
    ];
    
    return $mapeamento[$opcaoInteresse] ?? $opcaoInteresse;
}

?>