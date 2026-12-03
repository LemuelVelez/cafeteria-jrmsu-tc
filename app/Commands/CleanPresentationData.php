<?php

namespace App\Commands;

use App\Services\AuditLogService;
use App\Services\DatabaseBackupService;
use App\Services\MediaStorageService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use CodeIgniter\Database\BaseConnection;
use RuntimeException;
use Throwable;

/** Back up and remove presentation history without resetting master data or stock. */
final class CleanPresentationData extends BaseCommand
{
    protected $group = 'Cafeteria';
    protected $name = 'cafe:clean';
    protected $description = 'Back up and remove old accounts and transaction history while keeping master data and stock.';
    protected $usage = 'cafe:clean [--keep=emails] [--before=YYYY-MM-DD] [--include-cash-records] [--yes]';
    protected $options = [
        '--keep' => 'Comma-separated extra account emails to preserve.',
        '--before' => 'Only remove or deactivate accounts created before YYYY-MM-DD.',
        '--include-cash-records' => 'Also remove cash counts, revisions, daily inventory checks and on-call work entries.',
        '--yes' => 'Skip the CLEAN confirmation prompt.',
    ];

    private const PROTECTED_EMAILS = [
        'admin@jrmsu.edu.ph',
        'cashier@jrmsu.edu.ph',
        'rider@jrmsu.edu.ph',
        'customer@jrmsu.edu.ph',
    ];

    private const TRANSACTION_TABLES = [
        'sms_dispatch_attempts',
        'sms_outbox',
        'push_delivery_receipts',
        'push_outbox',
        'notifications',
        'order_cancellation_requests',
        'order_handoffs',
        'order_issues',
        'order_status_history',
        'promo_usages',
        'payments',
        'reviews',
        'order_items',
        'orders',
        'queue_counters',
    ];

    private const CASH_TABLES = [
        'cash_count_revisions',
        'cash_counts',
        'daily_inventory_checks',
        'on_call_work_entries',
    ];

    public function run(array $params): int
    {
        try {
            $options = $this->parseOptions($params);
        } catch (Throwable $e) {
            CLI::error($e->getMessage());
            return EXIT_ERROR;
        }

        CLI::write('This removes all order and notification history, even for protected accounts.', 'yellow');
        CLI::write('Master data, stock balances, ledgers and attendance records will be retained.', 'yellow');
        if ($options['include-cash-records']) {
            CLI::write('Cash records, revisions, daily inventory checks and on-call work entries will also be removed.', 'yellow');
        }
        if (! $options['yes'] && CLI::prompt('Type CLEAN to continue') !== 'CLEAN') {
            CLI::write('Cleanup cancelled.', 'yellow');
            return EXIT_SUCCESS;
        }

        try {
            $backup = (new DatabaseBackupService())->create();
        } catch (Throwable $e) {
            CLI::error('Backup failed; cleanup was not started: ' . $e->getMessage());
            return EXIT_ERROR;
        }
        CLI::write('Backup created: ' . $backup, 'green');

        $counts = [];
        $avatars = [];
        $db = null;
        $started = false;

        try {
            $db = db_connect();
            if (! $db->transException(true)->transStart()) {
                throw new RuntimeException('Unable to start the cleanup transaction.');
            }
            $started = true;

            // Preserve stock history, especially ingredient movements with an order cascade.
            foreach (['inventory_movements', 'ingredient_movements'] as $table) {
                if ($db->tableExists($table)) {
                    $this->requireSuccess($db->table($table)->where('order_id IS NOT NULL', null, false)
                        ->update(['order_id' => null]), $table);
                    $counts[$table . ' (orders detached)'] = $db->affectedRows();
                }
            }

            foreach (self::TRANSACTION_TABLES as $table) {
                $this->deleteAll($db, $table, $counts);
            }

            if ($db->tableExists('promos')) {
                $this->requireSuccess($db->table('promos')->where('1=1', null, false)
                    ->update(['used_count' => 0]), 'promos');
                $counts['promos (usage reset)'] = $db->affectedRows();
            }

            if ($options['include-cash-records']) {
                foreach (self::CASH_TABLES as $table) {
                    $this->deleteAll($db, $table, $counts);
                }
            }

            $counts['users deleted'] = 0;
            $counts['users deactivated (has staff records)'] = 0;
            $counts['users.status (rows changed)'] = 0;
            foreach (['user_auth_tokens', 'push_subscriptions'] as $table) {
                if ($db->tableExists($table)) {
                    $counts[$table] = 0;
                }
            }

            if ($db->tableExists('users')) {
                $protected = array_values(array_unique(array_merge(self::PROTECTED_EMAILS, $options['keep'])));
                $builder = $db->table('users')->select('id, avatar')->where('role <>', 'admin')->whereNotIn('email', $protected);
                if ($options['before'] !== null) {
                    $builder->where('created_at <', $options['before'] . ' 00:00:00');
                }
                $candidates = $builder->get()->getResultArray();

                foreach ($candidates as $candidate) {
                    $id = (int) $candidate['id'];
                    if ($this->hasStaffRecords($db, $id, $options['include-cash-records'])) {
                        $this->requireSuccess($db->table('users')->where('id', $id)
                            ->update(['status' => 'inactive']), 'users');
                        $counts['users.status (rows changed)'] += $db->affectedRows();
                        $counts['users deactivated (has staff records)']++;
                        continue;
                    }

                    foreach (['user_auth_tokens', 'push_subscriptions'] as $table) {
                        if ($db->tableExists($table)) {
                            $this->requireSuccess($db->table($table)->where('user_id', $id)->delete(), $table);
                            $counts[$table] += $db->affectedRows();
                        }
                    }
                    $this->requireSuccess($db->table('users')->where('id', $id)->delete(), 'users');
                    $deleted = $db->affectedRows();
                    $counts['users deleted'] += $deleted;
                    if ($deleted > 0 && ! empty($candidate['avatar'])) {
                        $avatars[] = (string) $candidate['avatar'];
                    }
                }
            }

            if (! $db->transComplete()) {
                throw new RuntimeException('Unable to commit the cleanup transaction.');
            }
            $started = false;
        } catch (Throwable $e) {
            if ($started) {
                $db->transRollback();
            }
            CLI::error('Cleanup failed; the transaction was rolled back: ' . $e->getMessage());
            return EXIT_ERROR;
        }

        // Remove media only after the database transaction has committed.
        foreach (array_unique($avatars) as $path) {
            try {
                (new MediaStorageService())->delete($path);
            } catch (Throwable $e) {
                CLI::error('An avatar could not be removed: ' . $e->getMessage());
            }
        }

        $rows = [];
        $auditCounts = [];
        foreach ($counts as $item => $count) {
            $rows[] = [$item, (string) $count];
            // Store table names as values so audit scrubbing retains count-only token statistics.
            $auditCounts[] = ['item' => $item, 'rows' => $count];
        }
        $result = EXIT_SUCCESS;
        try {
            if (! $db->tableExists('audit_logs')) {
                throw new RuntimeException('The audit_logs table is missing.');
            }
            (new AuditLogService())->record('presentation_cleanup', 'database', null, [
                'counts' => $auditCounts,
                'backup' => $backup,
                'include_cash_records' => $options['include-cash-records'],
                'before' => $options['before'],
            ]);
        } catch (Throwable $e) {
            CLI::error('Cleanup committed, but the audit entry could not be saved: ' . $e->getMessage());
            $result = EXIT_ERROR;
        }

        $rows[] = ['Backup file', $backup];
        CLI::write('Presentation cleanup committed.', 'green');
        CLI::table($rows, ['Item', 'Rows']);
        CLI::write('Restore the database with: cafe db restore writable/backups/' . $backup, 'yellow');
        return $result;
    }

    private function deleteAll(BaseConnection $db, string $table, array &$counts): void
    {
        if ($db->tableExists($table)) {
            $this->requireSuccess($db->table($table)->where('1=1', null, false)->delete(), $table);
            $counts[$table] = $db->affectedRows();
        }
    }

    private function requireSuccess(bool $success, string $table): void
    {
        if (! $success) {
            throw new RuntimeException('Cleanup statement failed for ' . $table . '.');
        }
    }

    private function hasStaffRecords(BaseConnection $db, int $id, bool $includeCashRecords): bool
    {
        $references = [
            'attendance_punches' => ['user_id'],
            'attendance_shifts' => ['user_id'],
            'attendance_pay_rates' => ['user_id'],
        ];
        if (! $includeCashRecords) {
            $references += [
                'cash_counts' => ['prepared_by', 'checked_by'],
                'daily_inventory_checks' => ['prepared_by', 'checked_by'],
                'on_call_work_entries' => ['recorded_by'],
            ];
        }

        foreach ($references as $table => $columns) {
            if (! $db->tableExists($table)) {
                continue;
            }
            foreach ($columns as $column) {
                if ($db->table($table)->select($column)->where($column, $id)->limit(1)->get()->getNumRows() > 0) {
                    return true;
                }
            }
        }
        return false;
    }

    private function parseOptions(array $params): array
    {
        // Read the original Spark arguments to support both --key=value and --key value.
        $argv = $_SERVER['argv'] ?? [];
        $commandIndex = array_search($this->name, $argv, true);
        if ($commandIndex !== false) {
            $arguments = array_slice($argv, $commandIndex + 1);
        } else {
            $arguments = [];
            foreach ($params as $key => $value) {
                if (is_int($key)) {
                    $arguments[] = (string) $value;
                } else {
                    $option = '--' . ltrim($key, '-');
                    $arguments[] = $value === null || $value === true ? $option : $option . '=' . $value;
                }
            }
        }

        $options = ['keep' => [], 'before' => null, 'include-cash-records' => false, 'yes' => false];
        $seen = [];
        for ($i = 0, $length = count($arguments); $i < $length; $i++) {
            $argument = $arguments[$i];
            if (! str_starts_with($argument, '--')) {
                throw new RuntimeException('Unexpected cleanup argument: ' . $argument);
            }
            [$key, $value] = array_pad(explode('=', substr($argument, 2), 2), 2, null);
            if (! array_key_exists($key, $options) || isset($seen[$key])) {
                throw new RuntimeException('Unknown or repeated cleanup option: --' . $key);
            }
            $seen[$key] = true;
            if ($key === 'yes' || $key === 'include-cash-records') {
                if ($value !== null) {
                    throw new RuntimeException('--' . $key . ' does not accept a value.');
                }
                $options[$key] = true;
                continue;
            }
            if ($value === null && isset($arguments[$i + 1]) && ! str_starts_with($arguments[$i + 1], '-')) {
                $value = $arguments[++$i];
            }
            if ($value === null || trim($value) === '') {
                throw new RuntimeException('--' . $key . ' requires a value.');
            }
            if ($key === 'keep') {
                foreach (explode(',', $value) as $email) {
                    $email = strtolower(trim($email));
                    if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        throw new RuntimeException('--keep requires valid comma-separated email addresses.');
                    }
                    $options['keep'][] = $email;
                }
            } else {
                $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
                if ($date === false || $date->format('Y-m-d') !== $value) {
                    throw new RuntimeException('--before requires a valid YYYY-MM-DD date.');
                }
                $options['before'] = $value;
            }
        }
        return $options;
    }
}
