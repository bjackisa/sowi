<?php
declare(strict_types=1);

namespace Sowi\Service;

use Sowi\App;
use Sowi\Support\Ids;
use Sowi\Support\Phone;

/**
 * Generic, safe access to EVERY table for back-office tools and integrations:
 *
 *   GET    /api/v1/admin/resources                     list resources + schemas
 *   GET    /api/v1/admin/resources/{name}              paginate / search / filter / sort
 *   GET    /api/v1/admin/resources/{name}/{id}         one row
 *   POST   /api/v1/admin/resources/{name}              create
 *   PATCH  /api/v1/admin/resources/{name}/{id}         update
 *   DELETE /api/v1/admin/resources/{name}/{id}         delete
 *
 * Column types, enums, nullability and primary keys are read live from
 * INFORMATION_SCHEMA, so the API always matches the database. Policy below
 * decides what is hidden, read-only or handled by a dedicated endpoint
 * (orders and payments change state through business endpoints only).
 * Composite keys are addressed as "a~b" (e.g. category_pairings/executive-desks~executive-chairs).
 */
final class ResourceRegistry
{
    /** name => policy */
    public const RESOURCES = [
        'users'                  => ['group' => 'Clients', 'label' => 'Clients', 'search' => ['username', 'full_name', 'email', 'phone'], 'readonly' => ['username', 'last_login_at'], 'deletable' => false],
        'addresses'              => ['group' => 'Clients', 'label' => 'Addresses', 'search' => ['line1', 'city', 'zip']],
        'care_recipients'        => ['group' => 'Clients', 'label' => 'Care recipients', 'search' => ['full_name', 'relationship']],
        'user_sessions'          => ['group' => 'Clients', 'label' => 'Client sessions', 'hidden' => ['token_hash'], 'writable' => ['revoked_at'], 'creatable' => false],
        'otp_codes'              => ['group' => 'Clients', 'label' => 'Sign-in codes', 'hidden' => ['code_hash'], 'write' => false],
        'newsletter_subscribers' => ['group' => 'Clients', 'label' => 'Newsletter', 'search' => ['email']],
        'contact_messages'       => ['group' => 'Clients', 'label' => 'Website messages', 'search' => ['name', 'email', 'message'], 'writable' => ['status']],
        'service_categories'     => ['group' => 'Care', 'label' => 'Service categories', 'search' => ['code', 'name']],
        'services'               => ['group' => 'Care', 'label' => 'Care services', 'search' => ['code', 'name', 'slug']],
        'service_options'        => ['group' => 'Care', 'label' => 'Add-on options', 'search' => ['code', 'name']],
        'caregivers'             => ['group' => 'Care', 'label' => 'Caregivers', 'search' => ['full_name', 'email', 'phone', 'role']],
        'bookings'               => ['group' => 'Care', 'label' => 'Bookings', 'search' => ['ref', 'service_name', 'city', 'zip'],
                                     'writable' => ['start_date', 'start_time', 'care_notes', 'assigned_caregiver_id'], 'creatable' => false, 'deletable' => false],
        'booking_history'        => ['group' => 'Care', 'label' => 'Booking history', 'write' => false],
        'quotes'                 => ['group' => 'Billing', 'label' => 'Quotes', 'search' => ['ref'], 'write' => false],
        'invoices'               => ['group' => 'Billing', 'label' => 'Invoices', 'search' => ['ref', 'status'], 'writable' => ['notes', 'due_date'], 'creatable' => false],
        'payments'               => ['group' => 'Billing', 'label' => 'Payments', 'search' => ['merchant_ref', 'provider_id'], 'write' => false],
        'ledger_entries'         => ['group' => 'Billing', 'label' => 'Ledger', 'write' => false],
        'settlements'            => ['group' => 'Billing', 'label' => 'Commission settlements', 'write' => false],
        'settlement_queue'       => ['group' => 'Billing', 'label' => 'Settlement queue', 'write' => false],
        'documents'              => ['group' => 'Billing', 'label' => 'Documents', 'search' => ['ref', 'type'], 'writable' => ['status'], 'creatable' => false],
        'reviews'                => ['group' => 'Care', 'label' => 'Reviews', 'search' => ['author', 'body'], 'writable' => ['is_approved']],
        'tax_rates'              => ['group' => 'Billing', 'label' => 'Tax rates', 'search' => ['code', 'name', 'county']],
        'us_zips'                => ['group' => 'Care', 'label' => 'ZIP service area', 'search' => ['zip', 'city', 'county']],
        'service_areas'          => ['group' => 'Care', 'label' => 'Service areas', 'search' => ['county']],
        'settings'               => ['group' => 'Platform', 'label' => 'Settings', 'search' => ['key']],
        'notifications'          => ['group' => 'Platform', 'label' => 'Messages', 'search' => ['to_address', 'template'], 'write' => false],
        'staff_users'            => ['group' => 'Platform', 'label' => 'Staff', 'hidden' => ['password_hash'], 'search' => ['username', 'full_name'], 'readonly' => ['last_login_at']],
        'staff_sessions'         => ['group' => 'Platform', 'label' => 'Staff sessions', 'hidden' => ['token_hash'], 'writable' => ['revoked_at'], 'creatable' => false],
        'api_keys'               => ['group' => 'Platform', 'label' => 'API keys', 'hidden' => ['secret_hash'], 'writable' => ['name', 'scopes', 'is_active'], 'creatable' => false],
        'webhook_endpoints'      => ['group' => 'Platform', 'label' => 'Webhooks', 'hidden_on_list' => ['secret']],
        'webhook_deliveries'     => ['group' => 'Platform', 'label' => 'Webhook deliveries', 'write' => false],
        'integration_events'     => ['group' => 'Platform', 'label' => 'Integration events', 'write' => false],
        'audit_log'              => ['group' => 'Platform', 'label' => 'Audit log', 'write' => false],
        'cron_runs'              => ['group' => 'Platform', 'label' => 'Scheduled jobs', 'write' => false],
        'rate_limits'            => ['group' => 'Platform', 'label' => 'Rate limits', 'write' => false],
        'page_views'             => ['group' => 'Platform', 'label' => 'Page views', 'write' => false],
    ];

    /** @return array<int,array<string,mixed>> */
    public static function all(): array
    {
        $out = [];
        foreach (self::RESOURCES as $name => $p) {
            $out[] = ['name' => $name] + $p + ['label' => $p['label'] ?? ucfirst($name)];
        }
        return $out;
    }

    private const ALWAYS_READONLY = ['created_at', 'updated_at'];
    private const PHONE_COLUMNS = ['whatsapp', 'contact_whatsapp', 'ship_whatsapp', 'recipient_whatsapp'];

    /** @var array<string,array> */
    private static array $schemas = [];

    public static function exists(string $name): bool
    {
        return isset(self::RESOURCES[$name]);
    }

    public static function policy(string $name): array
    {
        return self::RESOURCES[$name] + ['search' => [], 'hidden' => [], 'readonly' => [], 'write' => true, 'creatable' => true, 'deletable' => true];
    }

    /** Live column metadata from INFORMATION_SCHEMA. */
    public static function schema(string $name): array
    {
        if (isset(self::$schemas[$name])) {
            return self::$schemas[$name];
        }
        $app = App::instance();
        $db = (string) $app->config('db.database');
        $cols = $app->all(
            'SELECT COLUMN_NAME AS name, DATA_TYPE AS type, COLUMN_TYPE AS column_type, IS_NULLABLE AS nullable, COLUMN_DEFAULT AS dflt,
                    COLUMN_KEY AS ckey, EXTRA AS extra, COLUMN_COMMENT AS comment, CHARACTER_MAXIMUM_LENGTH AS maxlen
             FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION',
            [$db, $name]
        );
        $pk = array_column($app->all(
            "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND CONSTRAINT_NAME = 'PRIMARY' ORDER BY ORDINAL_POSITION",
            [$db, $name]
        ), 'COLUMN_NAME');
        $fks = [];
        foreach ($app->all(
            'SELECT COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL', [$db, $name]) as $fk) {
            $fks[$fk['COLUMN_NAME']] = ['table' => $fk['REFERENCED_TABLE_NAME'], 'column' => $fk['REFERENCED_COLUMN_NAME']];
        }
        $policy = self::policy($name);
        $fields = [];
        foreach ($cols as $c) {
            $col = $c['name'];
            if (in_array($col, $policy['hidden'], true)) {
                continue;
            }
            $enum = null;
            if ($c['type'] === 'enum' && preg_match_all("/'((?:[^']|'')*)'/", $c['column_type'], $m)) {
                $enum = array_map(fn ($v) => str_replace("''", "'", $v), $m[1]);
            }
            $auto = str_contains((string) $c['extra'], 'auto_increment');
            $writable = $policy['write'] !== false
                && !$auto
                && !in_array($col, self::ALWAYS_READONLY, true)
                && !in_array($col, $policy['readonly'], true)
                && (!isset($policy['writable']) || in_array($col, $policy['writable'], true));
            $fields[] = [
                'name' => $col,
                'type' => self::logicalType($c['type'], $c['column_type']),
                'db_type' => $c['column_type'],
                'enum' => $enum,
                'nullable' => $c['nullable'] === 'YES',
                'default' => $c['dflt'],
                'required' => $c['nullable'] === 'NO' && $c['dflt'] === null && !$auto && !in_array($col, $pk, true),
                'primary' => in_array($col, $pk, true),
                'auto' => $auto,
                'writable' => $writable,
                'max_length' => $c['maxlen'] !== null ? (int) $c['maxlen'] : null,
                'references' => $fks[$col] ?? null,
                'format' => in_array($col, self::PHONE_COLUMNS, true) ? 'e164' : null,
                'comment' => $c['comment'] ?: null,
            ];
        }
        return self::$schemas[$name] = [
            'name' => $name,
            'label' => $policy['label'],
            'group' => $policy['group'],
            'primary_key' => $pk,
            'fields' => $fields,
            'search' => $policy['search'],
            'capabilities' => [
                'read' => true,
                'create' => $policy['write'] !== false && $policy['creatable'] !== false,
                'update' => $policy['write'] !== false,
                'delete' => $policy['write'] !== false && $policy['deletable'] !== false,
            ],
        ];
    }

    private static function logicalType(string $t, string $full): string
    {
        return match (true) {
            $t === 'tinyint' && str_contains($full, 'tinyint(1)') => 'boolean',
            in_array($t, ['int', 'bigint', 'smallint', 'tinyint', 'mediumint'], true) => 'integer',
            in_array($t, ['decimal', 'float', 'double'], true) => 'number',
            $t === 'json' => 'json',
            $t === 'datetime' || $t === 'timestamp' => 'datetime',
            $t === 'date' => 'date',
            $t === 'time' => 'time',
            $t === 'enum' => 'enum',
            $t === 'text' || $t === 'mediumtext' => 'text',
            default => 'string',
        };
    }

    /** @return array{items:array,total:int,page:int,per_page:int} */
    public static function list(string $name, array $q): array
    {
        $s = self::schema($name);
        $cols = array_column($s['fields'], null, 'name');
        $where = [];
        $args = [];
        $term = trim((string) ($q['q'] ?? ''));
        if ($term !== '' && $s['search']) {
            $where[] = '(' . implode(' OR ', array_map(fn ($c) => "`$c` LIKE ?", $s['search'])) . ')';
            foreach ($s['search'] as $_) {
                $args[] = '%' . $term . '%';
            }
        }
        foreach ((array) ($q['filter'] ?? []) as $col => $val) {
            if (!isset($cols[$col]) || is_array($val)) {
                continue;
            }
            if ($val === 'null') {
                $where[] = "`$col` IS NULL";
            } elseif (str_starts_with((string) $val, '>=') || str_starts_with((string) $val, '<=')) {
                $where[] = "`$col` " . substr((string) $val, 0, 2) . ' ?';
                $args[] = substr((string) $val, 2);
            } else {
                $where[] = "`$col` = ?";
                $args[] = $val;
            }
        }
        $sortCol = ltrim((string) ($q['sort'] ?? ''), '-');
        if (!isset($cols[$sortCol])) {
            $sortCol = isset($cols['created_at']) ? 'created_at' : ($s['primary_key'][0] ?? $s['fields'][0]['name']);
            $dir = 'DESC';
        } else {
            $dir = str_starts_with((string) $q['sort'], '-') ? 'DESC' : 'ASC';
        }
        $page = max(1, (int) ($q['page'] ?? 1));
        $per = max(1, min(200, (int) ($q['per_page'] ?? 25)));
        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $select = implode(', ', array_map(fn ($f) => '`' . $f['name'] . '`', $s['fields']));
        $app = App::instance();
        $total = (int) $app->value("SELECT COUNT(*) FROM `$name` $whereSql", $args);
        $rows = $app->all("SELECT $select FROM `$name` $whereSql ORDER BY `$sortCol` $dir LIMIT $per OFFSET " . (($page - 1) * $per), $args);
        $hideOnList = self::policy($name)['hidden_on_list'] ?? [];
        $rows = array_map(function ($r) use ($s, $hideOnList) {
            foreach ($hideOnList as $h) {
                if (isset($r[$h])) {
                    $r[$h] = '••••••';
                }
            }
            return self::cast($s, $r);
        }, $rows);
        return ['items' => $rows, 'total' => $total, 'page' => $page, 'per_page' => $per];
    }

    public static function get(string $name, string $id): ?array
    {
        $s = self::schema($name);
        [$where, $args] = self::pkWhere($s, $id);
        $select = implode(', ', array_map(fn ($f) => '`' . $f['name'] . '`', $s['fields']));
        $row = App::instance()->one("SELECT $select FROM `$name` WHERE $where", $args);
        return $row ? self::cast($s, $row) : null;
    }

    /** @return array{0:?array,1:array<string,string>} [row, errors] */
    public static function create(string $name, array $data): array
    {
        $s = self::schema($name);
        if (!$s['capabilities']['create']) {
            throw new \DomainException("Records in $name cannot be created through this endpoint.");
        }
        [$vals, $errors] = self::validate($s, $data, true);
        if ($errors) {
            return [null, $errors];
        }
        $pkField = count($s['primary_key']) === 1 ? self::field($s, $s['primary_key'][0]) : null;
        if ($pkField && !$pkField['auto'] && !isset($vals[$pkField['name']]) && $pkField['db_type'] === 'char(36)') {
            $vals[$pkField['name']] = Ids::uuid();
        }
        if ($name === 'users' && empty($vals['username'])) {
            $vals['username'] = \Sowi\Support\Username::generate((string) ($vals['full_name'] ?? ''));
            $vals['country'] ??= Phone::countryOf((string) ($vals['whatsapp'] ?? ''));
        }
        $app = App::instance();
        $cols = array_keys($vals);
        $app->run("INSERT INTO `$name` (" . implode(', ', array_map(fn ($c) => "`$c`", $cols)) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')', array_values($vals));
        $id = $pkField && $pkField['auto'] ? (string) $app->pdo()->lastInsertId() : implode('~', array_map(fn ($k) => (string) $vals[$k], $s['primary_key']));
        $row = self::get($name, $id);
        self::afterWrite($name, 'created', $id, $vals);
        return [$row, []];
    }

    /** @return array{0:?array,1:array<string,string>} */
    public static function update(string $name, string $id, array $data): array
    {
        $s = self::schema($name);
        if (!$s['capabilities']['update']) {
            throw new \DomainException("Records in $name are read-only here.");
        }
        [$vals, $errors] = self::validate($s, $data, false);
        if ($errors) {
            return [null, $errors];
        }
        if (!$vals) {
            return [self::get($name, $id), []];
        }
        [$where, $args] = self::pkWhere($s, $id);
        $set = implode(', ', array_map(fn ($c) => "`$c` = ?", array_keys($vals)));
        App::instance()->run("UPDATE `$name` SET $set WHERE $where", [...array_values($vals), ...$args]);
        self::afterWrite($name, 'updated', $id, $vals);
        return [self::get($name, $id), []];
    }

    public static function delete(string $name, string $id): bool
    {
        $s = self::schema($name);
        if (!$s['capabilities']['delete']) {
            throw new \DomainException("Records in $name cannot be deleted.");
        }
        [$where, $args] = self::pkWhere($s, $id);
        $ok = App::instance()->run("DELETE FROM `$name` WHERE $where", $args)->rowCount() > 0;
        if ($ok) {
            self::afterWrite($name, 'deleted', $id, []);
        }
        return $ok;
    }

    /** @return array{0:array<string,mixed>,1:array<string,string>} */
    private static function validate(array $s, array $data, bool $creating): array
    {
        $vals = [];
        $errors = [];
        foreach ($s['fields'] as $f) {
            $col = $f['name'];
            $present = array_key_exists($col, $data);
            if (!$f['writable'] && !($creating && $f['primary'] && !$f['auto'] && $present)) {
                continue;
            }
            if (!$present) {
                if ($creating && $f['required']) {
                    $errors[$col] = 'Required.';
                }
                continue;
            }
            $v = $data[$col];
            if ($v === null || $v === '') {
                if (!$f['nullable'] && $f['type'] !== 'string' && $f['type'] !== 'text') {
                    $errors[$col] = 'Required.';
                    continue;
                }
                $vals[$col] = $f['nullable'] ? null : '';
                continue;
            }
            switch ($f['type']) {
                case 'boolean':
                    $vals[$col] = filter_var($v, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
                    break;
                case 'integer':
                    if (!is_numeric($v) || (int) $v != $v) {
                        $errors[$col] = 'Must be a whole number.';
                    } else {
                        $vals[$col] = (int) $v;
                    }
                    break;
                case 'number':
                    if (is_numeric($v)) {
                        $vals[$col] = (string) $v;
                    } else {
                        $errors[$col] = 'Must be a number.';
                    }
                    break;
                case 'enum':
                    if (in_array((string) $v, $f['enum'] ?? [], true)) {
                        $vals[$col] = (string) $v;
                    } else {
                        $errors[$col] = 'Must be one of: ' . implode(', ', $f['enum'] ?? []);
                    }
                    break;
                case 'json':
                    if (is_string($v)) {
                        json_decode($v);
                        if (json_last_error() === JSON_ERROR_NONE) {
                            $vals[$col] = $v;
                        } else {
                            $errors[$col] = 'Must be valid JSON.';
                        }
                    } else {
                        $vals[$col] = json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                    }
                    break;
                case 'date':
                    if (\DateTimeImmutable::createFromFormat('!Y-m-d', (string) $v)) {
                        $vals[$col] = (string) $v;
                    } else {
                        $errors[$col] = 'Use YYYY-MM-DD.';
                    }
                    break;
                case 'datetime':
                    if (strtotime((string) $v) !== false) {
                        $vals[$col] = date('Y-m-d H:i:s', (int) strtotime((string) $v));
                    } else {
                        $errors[$col] = 'Invalid date/time.';
                    }
                    break;
                case 'time':
                    if (preg_match('/^\d{2}:\d{2}(:\d{2})?$/', (string) $v)) {
                        $vals[$col] = (string) $v;
                    } else {
                        $errors[$col] = 'Use HH:MM.';
                    }
                    break;
                default:
                    $v = is_scalar($v) ? (string) $v : '';
                    if ($f['format'] === 'e164') {
                        $e = Phone::e164($v);
                        if ($e) {
                            $vals[$col] = $e;
                        } else {
                            $errors[$col] = 'Enter a valid number in international format, e.g. +256772123456.';
                        }
                    } elseif ($f['max_length'] !== null && mb_strlen($v) > $f['max_length']) {
                        $errors[$col] = "At most {$f['max_length']} characters.";
                    } else {
                        $vals[$col] = $v;
                    }
            }
        }
        if (isset($vals['password']) || isset($data['password'])) {
            unset($vals['password']);
        }
        // staff_users: allow setting a password through the generic API.
        if ($s['name'] === 'staff_users' && !empty($data['password'])) {
            if (mb_strlen((string) $data['password']) < 10) {
                $errors['password'] = 'Use at least 10 characters.';
            } else {
                $vals['password_hash'] = password_hash((string) $data['password'], PASSWORD_DEFAULT);
            }
        } elseif ($s['name'] === 'staff_users' && $creating) {
            $errors['password'] = 'Set an initial password (10+ characters).';
        }
        return [$vals, $errors];
    }

    private static function field(array $s, string $name): ?array
    {
        foreach ($s['fields'] as $f) {
            if ($f['name'] === $name) {
                return $f;
            }
        }
        return null;
    }

    /** @return array{0:string,1:array} */
    private static function pkWhere(array $s, string $id): array
    {
        $pk = $s['primary_key'];
        if (!$pk) {
            throw new \DomainException('This table has no primary key.');
        }
        $parts = count($pk) > 1 ? explode('~', $id) : [$id];
        if (count($parts) !== count($pk)) {
            throw new \InvalidArgumentException('Composite key expected as ' . implode('~', $pk));
        }
        return [implode(' AND ', array_map(fn ($c) => "`$c` = ?", $pk)), $parts];
    }

    private static function cast(array $s, array $row): array
    {
        foreach ($s['fields'] as $f) {
            $k = $f['name'];
            if (!array_key_exists($k, $row) || $row[$k] === null) {
                continue;
            }
            $row[$k] = match ($f['type']) {
                'boolean' => (bool) $row[$k],
                'integer' => (int) $row[$k],
                'number' => (float) $row[$k],
                'json' => json_decode((string) $row[$k], true),
                default => $row[$k],
            };
        }
        return $row;
    }

    private static function afterWrite(string $name, string $op, string $id, array $vals): void
    {
        unset($vals['password_hash']);
        EventService::emit("resource.$name.$op", $name, $id, ['changed' => array_keys($vals)]);
        Audit::log("resource.$op", $name, $id, ['fields' => array_keys($vals)]);
        if (in_array($name, ['regions', 'districts', 'cities'], true)) {
            @unlink(App::root() . '/storage/locations-tree.json');
        }
    }
}
