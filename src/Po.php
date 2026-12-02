<?php
declare(strict_types=1);

namespace Vms;

/** Purchase-order rules shared by the PO endpoints. */
final class Po
{
    /** Statuses that count toward spend. Drafts and rejected POs never inflate totals. */
    public const COUNTED = ['Awaiting approval', 'Approved', 'Closed'];
    public const STATUSES = ['Draft', 'Awaiting approval', 'Approved', 'Closed', 'Rejected'];
    public const EDITABLE = ['Draft', 'Awaiting approval', 'Rejected'];

    /** One row per PO with names, invoiced, paid and balance. */
    public const SELECT = "SELECT p.*, s.name AS supplier, pr.name AS project, d.name AS department, cc.name AS cost_centre,
            cu.name AS created_by_name, au.name AS approved_by_name,
            COALESCE(i.invoiced, 0) AS invoiced, COALESCE(i.paid, 0) AS paid, ROUND(p.total - COALESCE(i.invoiced, 0), 2) AS balance
       FROM purchase_orders p
       JOIN suppliers s ON s.id = p.supplier_id
       JOIN po_dimensions pr ON pr.id = p.project_id
       JOIN po_dimensions d ON d.id = p.department_id
       JOIN po_dimensions cc ON cc.id = p.cost_centre_id
  LEFT JOIN users cu ON cu.id = p.created_by
  LEFT JOIN users au ON au.id = p.approved_by
  LEFT JOIN (SELECT po_id, SUM(amount) AS invoiced, SUM(paid) AS paid FROM invoices GROUP BY po_id) i ON i.po_id = p.id
      WHERE p.account_company_id = :c";

    public static function countedSql(string $alias = 'p'): string
    {
        return "$alias.status IN ('" . implode("','", self::COUNTED) . "')";
    }

    public static function canCreate(array $user): bool
    {
        return $user['role'] === 'admin' || $user['po_can_create'];
    }

    public static function canApprove(array $user): bool
    {
        return $user['role'] === 'admin' || $user['po_can_approve'];
    }

    public static function find(int $id, int $company): array
    {
        $po = Database::one(self::SELECT . ' AND p.id = :id', ['c' => $company, 'id' => $id]);
        if (!$po) {
            Api::fail('Purchase order not found.', 404);
        }
        return $po;
    }

    /** The 12 YYYY-MM months of the financial year that contains today. */
    public static function financialYear(int $startMonth): array
    {
        $now = new \DateTimeImmutable('today');
        $year = (int) $now->format('Y') - ((int) $now->format('n') < $startMonth ? 1 : 0);
        $first = new \DateTimeImmutable(sprintf('%d-%02d-01', $year, $startMonth));
        return array_map(fn ($i) => $first->modify("+$i months")->format('Y-m'), range(0, 11));
    }
}
