<?php
declare(strict_types=1);

namespace Vms;

use Vms\Database as DB;

/** Rules that belong to one record type: numbering, cross-field checks, side effects. */
final class Records
{
    /** @param int|null $id null when creating */
    public static function prepare(string $entity, array $data, ?array $current, array $user, Validator $v): array
    {
        $c = $user['account_company_id'];
        $now = date('Y-m-d H:i:s');
        switch ($entity) {
            case 'ticket':
                $data['updated_at'] = $now;
                $data['completed_at'] = $data['status'] === 'Complete' ? ($current['completed_at'] ?? $now) : null;
                if ($data['sub_type'] !== '' && $data['sub_type'] !== ($current['sub_type'] ?? null)) {
                    $ok = DB::scalar(
                        "SELECT 1 FROM dropdown_items WHERE account_company_id = ? AND list = 'Sub Type' AND name = ? AND value = ?",
                        [$c, $data['sub_type'], $data['main_type']]
                    );
                    if (!$ok) {
                        $v->add('sub_type', 'Choose a sub type of the main type.');
                    }
                }
                if (!$current) {
                    $next = (int) DB::scalar('SELECT COALESCE(MAX(CAST(SUBSTR(ref, 4) AS INTEGER)), 0) + 1 FROM tickets WHERE account_company_id = ?', [$c]);
                    $data += ['ref' => sprintf('TK-%04d', $next), 'created_by' => $user['id'], 'created_at' => $now];
                }
                break;
            case 'ticketDropdown':
            case 'vehicleDropdown':
                if ($data['list'] === 'Sub Type' && !DB::scalar(
                    "SELECT 1 FROM dropdown_items WHERE account_company_id = ? AND list = 'Main Type' AND value = ?",
                    [$c, $data['value']]
                )) {
                    $v->add('value', 'Enter an existing main type.');
                }
                if (!$current) {
                    $data += ['created_by' => $user['id'], 'created_at' => $now];
                }
                break;
            case 'vehicle':
                foreach (['fleet_no', 'registration'] as $k) {
                    $data[$k] = strtoupper((string) preg_replace('/\s+/', ' ', $data[$k]));
                }
                if (self::taken('vehicles', 'fleet_no', $data['fleet_no'], $c, $current)) {
                    $v->add('fleet_no', 'Another vehicle already has this ID.');
                }
                if ($data['registration'] !== '' && self::taken('vehicles', 'registration', $data['registration'], $c, $current)) {
                    $v->add('registration', 'Another vehicle already has this registration.');
                }
                if ($data['finance_type'] !== 'Cash' && !$data['finance_company_id']) {
                    $v->add('finance_company_id', 'Choose a finance company for Lease or HP.');
                }
                if (!$current) {
                    $data['created_at'] = $now;
                }
                break;
            case 'booking':
                if ($data['start_date'] && $data['end_date'] && $data['end_date'] < $data['start_date']) {
                    $v->add('end_date', 'End must be on or after the start date.');
                }
                if ($data['kind'] === 'Hire' && !$data['customer_id']) {
                    $v->add('customer_id', 'Choose the customer for a hire.');
                }
                $clash = DB::one(
                    'SELECT title FROM bookings WHERE account_company_id = ? AND vehicle_id = ? AND id <> ? AND start_date <= ? AND end_date >= ?',
                    [$c, $data['vehicle_id'], $current['id'] ?? 0, $data['end_date'], $data['start_date']]
                );
                if ($clash) {
                    $v->add('start_date', 'This vehicle is already booked then (' . $clash['title'] . ').');
                }
                break;
            case 'jobCard':
                if ($data['status'] === 'Completed' && !$data['odometer'] && $data['service_type_id']
                    && DB::scalar('SELECT speedo_required FROM service_types WHERE id = ?', [$data['service_type_id']])) {
                    $v->add('odometer', 'This service type needs an odometer reading.');
                }
                break;
            case 'recharge':
                if (!$current) {
                    $next = (int) DB::scalar('SELECT COALESCE(MAX(CAST(SUBSTR(ref, 4) AS INTEGER)), 0) + 1 FROM recharges WHERE account_company_id = ?', [$c]);
                    $data['ref'] = sprintf('RC-%05d', $next);
                } elseif ($current['approved']) {
                    Api::fail('An approved recharge can no longer be edited.', 409);
                }
                break;
            case 'supplier':
                if ($data['code'] === '') {
                    $next = (int) DB::scalar("SELECT COALESCE(MAX(CAST(SUBSTR(code, 5) AS INTEGER)), 0) + 1 FROM suppliers WHERE account_company_id = ? AND code LIKE 'SUP-%'", [$c]);
                    $data['code'] = sprintf('SUP-%04d', $next);
                }
                $data['code'] = strtoupper($data['code']);
                foreach (['name' => 'A supplier with this name already exists.', 'code' => 'Another supplier already has this code.'] as $k => $message) {
                    if (self::taken('suppliers', $k, $data[$k], $c, $current)) {
                        $v->add($k, $message);
                    }
                }
                if (!$current) {
                    $data['created_at'] = $now;
                }
                break;
            case 'invoice':
                if ($data['paid'] > $data['amount']) {
                    $v->add('paid', "Paid can't be more than the invoice amount.");
                }
                if ($data['paid'] > 0 && $data['payment_method'] === '') {
                    $v->add('payment_method', 'Choose how it was paid.');
                }
                $others = (float) DB::scalar('SELECT COALESCE(SUM(amount), 0) FROM invoices WHERE po_id = ? AND id <> ?', [$data['po_id'], $current['id'] ?? 0]);
                $total = (float) DB::scalar('SELECT total FROM purchase_orders WHERE id = ?', [$data['po_id']]);
                if ($data['po_id'] && round($others + $data['amount'], 2) > round($total, 2)) {
                    $v->add('amount', sprintf('Only £%s of this order is left to invoice.', number_format(max(0, $total - $others), 2)));
                }
                break;
        }
        return $data;
    }

    private static function taken(string $table, string $column, string $value, int $company, ?array $current): bool
    {
        return (bool) DB::scalar(
            "SELECT 1 FROM $table WHERE account_company_id = ? AND LOWER($column) = LOWER(?) AND id <> ?",
            [$company, $value, $current['id'] ?? 0]
        );
    }

    /** Removes the files that belong to a deleted record. */
    public static function dropFiles(string $entity, int $id): void
    {
        foreach (DB::all('SELECT id, stored_name FROM attachments WHERE entity = ? AND entity_id = ?', [$entity, $id]) as $a) {
            @unlink(Files::dir() . '/' . $a['stored_name']);
            DB::run('DELETE FROM attachments WHERE id = ?', [$a['id']]);
        }
    }
}

/** Stores uploads under storage/uploads (outside the web root) with a random name. */
final class Files
{
    public const DOCUMENTS = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'application/pdf' => 'pdf'];
    public const IMAGES = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];

    public static function dir(): string
    {
        return dirname(__DIR__) . '/storage/uploads';
    }

    /** @return array{stored:string,mime:string,size:int,name:string} */
    public static function receive(string $key, array $allowed, int $maxMb, string $types): array
    {
        $file = $_FILES[$key] ?? null;
        if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
            Api::fail('The file did not upload. Try again.', 400);
        }
        if ($file['size'] > $maxMb * 1024 * 1024) {
            Api::fail("Files must be $maxMb MB or smaller.", 422);
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) ?: '';
        if (!isset($allowed[$mime])) {
            Api::fail("Only $types files are allowed.", 422);
        }
        $stored = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
        if (!move_uploaded_file($file['tmp_name'], self::dir() . "/$stored")) {
            Api::fail('The file could not be saved.', 500);
        }
        return ['stored' => $stored, 'mime' => $mime, 'size' => (int) $file['size'], 'name' => mb_substr(basename((string) $file['name']), 0, 200)];
    }

    public static function send(string $stored, string $mime, string $name): never
    {
        $path = self::dir() . '/' . basename($stored);
        if (!is_file($path)) {
            Api::fail('File not found.', 404);
        }
        header('Content-Type: ' . $mime);
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        header('Content-Length: ' . filesize($path));
        header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode($name));
        readfile($path);
        exit;
    }
}
