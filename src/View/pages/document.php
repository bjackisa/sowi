<?php
declare(strict_types=1);

use Sowi\Service\DocumentService;

function page_document(string $ref): void
{
    $doc = DocumentService::byRef($ref);
    if (!$doc) {
        page_404();
        return;
    }
    if (trim((string) ($doc['hub_url'] ?? '')) === '') {
        $doc = DocumentService::refresh($doc);
    }
    $hubUrl = trim((string) ($doc['hub_url'] ?? ''));
    if ($hubUrl !== '') {
        header('Location: ' . $hubUrl, true, 302);
        exit;
    }
    $pdf = (string) ($doc['pdf_base64'] ?? '');
    if ($pdf !== '') {
        $bytes = base64_decode($pdf, true);
        if ($bytes !== false) {
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '', (string) $doc['filename']) . '"');
            header('Content-Length: ' . strlen($bytes));
            header('Cache-Control: private, max-age=300');
            echo $bytes;
            exit;
        }
    }
    header('Content-Type: text/html; charset=utf-8');
    echo (string) ($doc['html'] ?? '<p>Document unavailable.</p>');
    exit;
}
