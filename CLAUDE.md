# BIL Intercâmbios - Website Consultoria

## Visão Geral
Formulário de contato/consultoria do site bil.com.br. PHP puro integrado com n8n via webhook. Hospedado na Hostgator em /public_html/consultoria.

## Stack
- PHP (shared hosting Hostgator)
- Sem framework
- Integração com n8n via webhook
- Deploy via FTP (extensão SFTP no VS Code)

## Arquivos
- `formulario.php` — formulário principal de contato
- `functions.php` / `functions_1.php` — funções auxiliares
- `conf.php` — configurações (NÃO commitar — contém credenciais)
- `error_log` — log de erros do PHP (NÃO commitar)

## Regras
- conf.php está no .gitignore — contém credenciais do n8n/webhook
- Deploy: SFTP Upload no VS Code direto para Hostgator
- Testar sempre em staging antes de subir pra produção se possível
- Qualquer mudança na integração n8n deve ser alinhada com Luis

## Deploy
- Host: ftp.bil.com.br
- Usuário: lcparreira@bil.com.br
- Path remoto: /public_html/consultoria
