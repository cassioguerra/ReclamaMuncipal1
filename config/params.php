<?php

return [
    'adminEmail' => 'admin@example.com',
    'senderEmail' => 'noreply@example.com',
    'senderName' => 'ReclamaMunicipal',
    // URL pública usada nos links dos e-mails (evita links forjados via cabeçalho Host). Sem APP_URL a recuperação de senha fica desativada.
    'baseUrl' => rtrim((string) getenv('APP_URL'), '/'),
    // Validade do link de recuperação de senha (segundos).
    'resetTokenTtl' => 3600,
];