<?php
declare(strict_types=1);

namespace Vms;

/** Form fields for staff accounts and PO permissions (administrators only). */
final class Users
{
    public const PASSWORD_HELP = 'At least 8 characters with a letter and a number.';

    public static function fields(bool $creating): array
    {
        $req = ['required' => true];
        return [
            ['name' => 'first_name', 'label' => 'First name', 'type' => 'text', 'maxLength' => 60] + $req,
            ['name' => 'last_name', 'label' => 'Last name', 'type' => 'text', 'maxLength' => 60] + $req,
            ['name' => 'email', 'label' => 'Email', 'type' => 'email'] + $req,
            ['name' => 'mobile', 'label' => 'Mobile', 'type' => 'tel'],
            ['name' => 'role', 'label' => 'Role', 'type' => 'select', 'options' => ['staff', 'admin']] + $req,
            ['name' => 'team', 'label' => 'Team', 'type' => 'select', 'list' => 'Team'] + $req,
            ['name' => 'password', 'label' => 'Temporary password', 'type' => 'password', 'required' => $creating,
                'help' => $creating ? self::PASSWORD_HELP : 'Leave blank to keep the current one.'],
            ['name' => 'active', 'label' => 'Account active', 'type' => 'checkbox', 'default' => 1],
            ['name' => 'access_tickets', 'label' => 'Support Ticket access', 'type' => 'checkbox', 'default' => 1],
            ['name' => 'access_vehicles', 'label' => 'Vehicle Management access', 'type' => 'checkbox', 'default' => 1],
            ['name' => 'access_po', 'label' => 'Supplier PO access', 'type' => 'checkbox', 'default' => 1],
        ];
    }

    public static function permissionFields(): array
    {
        return [
            ['name' => 'po_can_create', 'label' => 'Can create purchase orders', 'type' => 'checkbox'],
            ['name' => 'po_can_approve', 'label' => 'Can approve purchase orders', 'type' => 'checkbox'],
            ['name' => 'po_approval_limit', 'label' => 'Approval limit (£)', 'type' => 'money', 'help' => '0 = no limit'],
        ];
    }

    public static function names(string $first, string $last): array
    {
        return ['name' => trim("$first $last"), 'initials' => mb_strtoupper(mb_substr($first, 0, 1) . mb_substr($last, 0, 1))];
    }

    public static function checkPassword(string $field, string $password, Validator $v): void
    {
        if (mb_strlen($password) < 8 || mb_strlen($password) > 72 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
            $v->add($field, 'Use 8 to 72 characters with a letter and a number.');
        }
    }

    public static function checkEmail(string $email, int $exceptId, Validator $v): void
    {
        if ($email !== '' && Database::scalar('SELECT 1 FROM users WHERE email = ? AND id <> ?', [$email, $exceptId])) {
            $v->add('email', 'That email is already in use.');
        }
    }
}
