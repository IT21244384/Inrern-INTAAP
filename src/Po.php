<?php
declare(strict_types=1);

namespace Vms;

/** Purchase-order rules shared by the PO endpoints. */
final class Po
{
    /** Statuses that count toward spend. Drafts and rejected POs never inflate totals. */
    public const COUNTED = ['Awaiting approval', 'Approved', 'Paid'];
    public const STATUSES = ['Draft', 'Awaiting approval', 'Approved', 'Paid', 'Rejected'];
    public const DEPARTMENTS = ['IT', 'Garage', 'Payroll', 'Operations'];

    public static function countedSql(string $alias = 'p'): string
    {
        return "$alias.status IN ('" . implode("','", self::COUNTED) . "')";
    }
}
