<?php

declare(strict_types=1);

namespace Moby;

use PHPMailer\PHPMailer\PHPMailer;

function composeContact(PHPMailer $mail, array $data, bool $confirmation): void
{
    $mail->isHTML(true);
    $mail->Encoding = PHPMailer::ENCODING_QUOTED_PRINTABLE;
    $mail->addEmbeddedImage(__DIR__ . '/../assets/img/Logos/moby_logo_horizontal.png', 'moby-logo', 'moby.png');

    $title = $confirmation ? 'Recebemos sua mensagem!' : 'Novo pedido de orçamento';
    $intro = $confirmation
        ? "Olá, {$data['name']}! Obrigado por entrar em contato com a Moby. Nossa equipe vai analisar seu pedido e responder por e-mail."
        : 'Uma nova solicitação chegou pelo formulário do site.';
    $note = $confirmation
        ? 'Quer acrescentar algum detalhe? Basta responder a este e-mail.'
        : 'Use a opção Responder para falar diretamente com quem enviou o pedido.';
    $notice = $confirmation
        ? 'Se você não fez esta solicitação, ignore este e-mail e não abra links da mensagem enviada.'
        : 'Os dados acima foram informados pelo visitante.';
    $fullName = $data['name'] . ' ' . $data['surname'];
    $details = $confirmation ? '' : "Nome: $fullName\nE-mail: {$data['email']}\n";
    $mail->AltBody = "Moby Facilities\n$title\n\n$intro\n\n{$details}Assunto: {$data['about']}\n"
        . "Mensagem:\n{$data['message']}\n\n$note\n\n$notice";

    $escape = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $intro = $escape($intro);
    $subject = $escape($data['about']);
    $message = nl2br($escape($data['message']), false);
    $contact = '';
    if (!$confirmation) {
        $name = $escape($fullName);
        $email = $escape($data['email']);
        $at = strrpos($data['email'], '@');
        $address = rawurlencode(substr($data['email'], 0, $at)) . substr($data['email'], $at);
        $contact = <<<HTML
        <p style="margin:0 0 20px"><strong style="color:#063d42">$name</strong><br>
        <a href="mailto:$address" style="color:#006970">$email</a></p>
        HTML;
    }

    // Estilos inline e tabelas para leitores de e-mail que não carregam o CSS do site.
    $mail->Body = <<<HTML
    <!doctype html>
    <html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>$title</title></head>
    <body style="margin:0;background:#f1f7f5">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" bgcolor="#f1f7f5">
    <tr><td align="center" style="padding:24px 12px">
    <!--[if mso]><table role="presentation" width="600"><tr><td><![endif]-->
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" bgcolor="#ffffff"
      style="max-width:600px;table-layout:fixed;border-radius:18px;overflow:hidden;font-family:Avenir,'Segoe UI',Arial,sans-serif;text-align:left;color:#405d60;font-size:16px;line-height:1.55">
    <tr><td style="padding:22px 6%">
      <img src="cid:moby-logo" width="128" height="52" alt="Moby Facilities" style="display:block;border:0">
    </td></tr>
    <tr><td bgcolor="#063d42" style="padding:26px 6%">
      <p style="margin:0 0 8px;color:#64efcb;font-size:12px;font-weight:bold;letter-spacing:2px">ORÇAMENTO</p>
      <h1 style="margin:0;color:#ffffff;font-size:28px;line-height:1.2">$title</h1>
    </td></tr>
    <tr><td style="padding:26px 6%;overflow-wrap:anywhere;word-break:break-word">
      <p style="margin:0 0 20px">$intro</p>
      $contact
      <div style="background:#f1f7f5;border-left:4px solid #007464;padding:18px">
        <strong style="color:#006970;font-size:14px">Assunto</strong>
        <p style="margin:3px 0 16px;color:#063d42;font-weight:bold">$subject</p>
        <strong style="color:#006970;font-size:14px">Mensagem</strong>
        <p style="margin:3px 0 0">$message</p>
      </div>
      <p style="margin:22px 0 0;color:#063d42">$note</p>
    </td></tr>
    <tr><td style="border-top:1px solid #d5e3e1;padding:18px 6%;font-size:13px">
      <strong style="color:#006970">Moby Facilities</strong><br>$notice
    </td></tr>
    </table>
    <!--[if mso]></td></tr></table><![endif]-->
    </td></tr></table></body></html>
    HTML;
}
