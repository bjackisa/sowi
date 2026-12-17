<?php
declare(strict_types=1);

namespace Sowi\Http;

use Sowi\App;

/**
 * JSON API envelope: identical shape to the Jackisa License Hub and the
 * jackisa.com mobile API: `api_status` + `api_version` + `data` | `errors`.
 */
final class Response
{
    public const VERSION = '1.0';

    /** @param array<string,mixed> $data  @param array<string,mixed> $extra */
    public static function ok(array $data = [], string $status = '200', array $extra = []): never
    {
        self::emit(array_merge(['api_status' => $status, 'api_version' => self::VERSION, 'data' => $data], $extra), (int) $status);
    }

    public static function created(array $data = []): never
    {
        self::ok($data, '201');
    }

    /** @param array<string,mixed> $extra  e.g. ['fields' => ['contact.whatsapp' => '...']] */
    public static function error(string $errorId, string $text, int $httpStatus = 400, array $extra = []): never
    {
        self::emit(array_merge([
            'api_status'  => (string) $httpStatus,
            'api_version' => self::VERSION,
            'errors'      => ['error_id' => $errorId, 'error_text' => $text],
        ], $extra), $httpStatus);
    }

    /** 422 with per-field messages (dot paths matching the request body). */
    public static function invalid(array $fields, string $text = 'Please check the highlighted fields.'): never
    {
        self::error('422', $text, 422, ['fields' => $fields]);
    }

    /** Paginated list: data.items + data.pagination. */
    public static function page(array $items, int $total, int $page, int $perPage, array $extra = []): never
    {
        self::ok(array_merge([
            'items' => $items,
            'pagination' => [
                'page' => $page, 'per_page' => $perPage, 'total' => $total,
                'pages' => $perPage > 0 ? (int) ceil($total / $perPage) : 1,
            ],
        ], $extra));
    }

    public static function csv(string $filename, array $header, iterable $rows): never
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '', $filename) . '"');
        header('Cache-Control: no-store');
        $out = fopen('php://output', 'w');
        fputcsv($out, $header);
        foreach ($rows as $row) {
            fputcsv($out, array_values($row));
        }
        fclose($out);
        exit;
    }

    /** @param array<string,mixed> $payload */
    public static function emit(array $payload, int $httpStatus = 200): never
    {
        if (!headers_sent()) {
            http_response_code($httpStatus);
            header('Content-Type: application/json; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: no-store');
        }
        $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
        if ($json === false) {
            App::instance()->log('error', 'response encode failed', ['error' => json_last_error_msg()]);
            http_response_code(500);
            $json = json_encode(['api_status' => '500', 'api_version' => self::VERSION, 'errors' => ['error_id' => '500', 'error_text' => 'response_encode_failed']]);
        }
        echo $json;
        exit;
    }
}
