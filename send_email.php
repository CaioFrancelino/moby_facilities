<?php

declare(strict_types=1);

use function Moby\{contactFields, contactMail, mailConfig, privateDirectory, requestStatus, retryAfter};

ini_set('display_errors', '0');
header('Content-Type: text/plain; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
umask(0077);

function rejectContact(int $status, string $message): never
{
    http_response_code($status);
    exit($message);
}

try {
    require __DIR__ . '/src/contact.php';
    $status = requestStatus($_SERVER);
    if ($status === 405) {
        header('Allow: POST');
    }
    if ($status !== 200) {
        rejectContact($status, 'Solicitação inválida. Use o formulário de contato do site.');
    }

    require __DIR__ . '/vendor/autoload.php';
    $data = contactFields($_POST);
    if ($data === null) {
        rejectContact(422, 'Confira os campos obrigatórios, o e-mail e o tamanho da mensagem.');
    }
    $directory = privateDirectory();
    $delay = retryAfter($directory, $_SERVER['REMOTE_ADDR'] ?? '', time());
    if ($delay > 0) {
        header('Retry-After: ' . $delay);
        rejectContact(429, 'Limite de envios atingido. Tente novamente em alguns minutos.');
    }
    $mail = contactMail($data, mailConfig($directory));
    if (!$mail->send()) {
        throw new RuntimeException();
    }
    header('Location: agradecimento.html', true, 303);
} catch (Throwable $error) {
    error_log('Moby: falha no contato (' . $error::class . ').');
    rejectContact(503, 'Não foi possível enviar sua mensagem agora. Tente novamente mais tarde.');
}
