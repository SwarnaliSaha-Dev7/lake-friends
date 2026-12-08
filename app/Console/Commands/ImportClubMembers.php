<?php

namespace App\Console\Commands;

use App\Models\ActionApproval;
use App\Models\GstRate;
use App\Models\Member;
use App\Models\MembershipFormDetail;
use App\Models\MembershipPlanType;
use App\Models\MembershipPurchaseHistory;
use App\Models\MembershipType;
use App\Models\PaymentHistory;
use App\Models\User;
use App\Models\Wallet;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * One-time import of old club members from a CSV file.
 *
 * CSV columns (header row required):
 *   member_code, name, address, phone, spouse_name, spouse_member_code, phone_original
 *
 * Example (test with 5 rows, nothing saved):
 *   php artisan import:club-members storage/app/import/annual_members.csv --plan=1 --start=2026-04-01 --expiry=2027-03-31 --user=1 --limit=5 --dry-run
 */
class ImportClubMembers extends Command
{
    // Old: signature without --test option
    // protected $signature = 'import:club-members
    //     {file : Path to the CSV file}
    //     {--plan= : membership_plan_types.id (1 = Annual, 3 = Lifetime)}
    //     {--user= : users.id of the admin the import runs as}
    //     {--start= : Plan start date (Y-m-d). Default: today}
    //     {--expiry= : Plan expiry date (Y-m-d). Ignored for lifetime plans}
    //     {--payment-mode=cash : Payment mode saved in payment_histories}
    //     {--limit=0 : Import only the first N rows (0 = all)}
    //     {--dry-run : Check the file and show what would be saved, without saving}';

    protected $signature = 'import:club-members
        {file : Path to the CSV file}
        {--plan= : membership_plan_types.id (1 = Annual, 3 = Lifetime)}
        {--user= : users.id of the admin the import runs as}
        {--start= : Plan start date (Y-m-d). Default: today}
        {--expiry= : Plan expiry date (Y-m-d). Ignored for lifetime plans}
        {--payment-mode=cash : Payment mode saved in payment_histories}
        {--limit=0 : Import only the first N rows (0 = all)}
        {--dry-run : Check the file and show what would be saved, without saving}
        {--test : Insert the rows, then ask at the end: rollback or commit}';

    protected $description = 'Bulk import old club members from CSV';

    public function handle(): int
    {
        // ── 1. Run as the given admin user (needed for club_id(), MR/bill no, logs) ──
        $user = User::find($this->option('user'));
        if (!$user || !$user->club_id) {
            $this->error('User not found or user has no club_id. Pass a valid --user=<users.id>.');
            return self::FAILURE;
        }
        Auth::login($user);
        $clubId = $user->club_id;

        // ── 2. Load plan, membership type and GST ──
        $membershipType = MembershipType::where('name', 'Club Membership')
            ->where('club_id', $clubId)
            ->first();
        if (!$membershipType) {
            $this->error('"Club Membership" type not found for club ' . $clubId);
            return self::FAILURE;
        }

        $plan = MembershipPlanType::where('id', $this->option('plan'))
            ->where('membership_type_id', $membershipType->id)
            ->first();
        if (!$plan) {
            $this->error('Plan ' . $this->option('plan') . ' not found under Club Membership.');
            return self::FAILURE;
        }

        $startDate = $this->option('start') ? Carbon::parse($this->option('start')) : Carbon::today();
        if ($plan->is_lifetime) {
            $expiryDate = null; // Lifetime membership
        } elseif ($this->option('expiry')) {
            $expiryDate = Carbon::parse($this->option('expiry'));
        } else {
            $expiryDate = $startDate->copy()->addMonths((int) $plan->duration_months);
        }

        $gstPercentage = (float) (GstRate::where('club_id', $clubId)
            ->where('gst_type', 'plan_purchase')
            ->value('gst_percentage') ?? 0);

        $fee       = (float) $plan->price;
        $gstAmount = round(($fee * $gstPercentage) / 100, 2);
        $netAmount = round($fee + $gstAmount, 2);

        $this->info("Plan: {$plan->name} (id {$plan->id}, lifetime=" . ($plan->is_lifetime ? 'yes' : 'no') . ')');
        $this->info('Dates: ' . $startDate->toDateString() . ' to ' . ($expiryDate ? $expiryDate->toDateString() : 'NULL (lifetime)'));
        $this->info("Fee: {$fee} + GST {$gstPercentage}% ({$gstAmount}) = {$netAmount}");
        if ($plan->name && stripos($plan->name, 'lifetime') !== false && !$plan->is_lifetime) {
            $this->warn('WARNING: plan name says Lifetime but is_lifetime = 0, so an expiry date will be saved.');
        }

        // ── 3. Read CSV ──
        $rows = $this->readCsv($this->argument('file'));
        if ($rows === null) {
            return self::FAILURE;
        }
        $limit = (int) $this->option('limit');
        if ($limit > 0) {
            $rows = array_slice($rows, 0, $limit);
        }
        $this->info('Rows to process: ' . count($rows) . ($this->option('dry-run') ? '  [DRY RUN - nothing will be saved]' : ''));

        // ── Test mode: one outer transaction, rolled back at the end ──
        $testMode = $this->option('test') && !$this->option('dry-run');
        if ($testMode) {
            $this->warn('[TEST MODE] Rows will be inserted and then ROLLED BACK at the end.');
            DB::beginTransaction();
        }

        // ── 4. Import row by row ──
        $imported = 0;
        $skipped  = 0;
        $failed   = [];

        foreach ($rows as $lineNo => $row) {
            $code = trim($row['member_code'] ?? '');
            $name = trim($row['name'] ?? '');

            if ($code === '' || $name === '') {
                $failed[] = "Line {$lineNo}: member_code or name is empty";
                continue;
            }

            $exists = Member::withTrashed()
                ->where('club_id', $clubId)
                ->where('member_code', $code)
                ->exists();
            if ($exists) {
                $this->line("SKIP  {$code} {$name} (member_code already exists)");
                $skipped++;
                continue;
            }

            $phone = $this->pickPhone($row['phone'] ?? '', $row['phone_original'] ?? '');

            // DOB / DOA (both nullable)
            $dob = $this->normalizeDate($row['dob'] ?? '');
            $doa = $this->normalizeDate($row['doa'] ?? '');

            // Exempted member with no DOA -> FY start date 25 years before current FY
            $isExempted = strtolower(trim($row['exempted'] ?? '')) === 'exempted';
            if ($isExempted && $doa === null) {
                $currentFyStart = Carbon::parse(financialYearRange(now())[0]);
                $doa = $currentFyStart->subYears(25)->toDateString();
            }

            if ($this->option('dry-run')) {
                // Old: dry-run line without DOB / DOA
                // $this->line("OK    {$code} | {$name} | phone: " . ($phone ?: '-') . ' | spouse: ' . (trim($row['spouse_name'] ?? '') ?: '-'));
                $this->line("OK    {$code} | {$name} | phone: " . ($phone ?: '-') . ' | spouse: ' . (trim($row['spouse_name'] ?? '') ?: '-')
                    . ' | dob: ' . ($dob ?? '-') . ' | doa: ' . ($doa ?? '-') . ($isExempted ? ' | Exempted' : ''));
                $imported++;
                continue;
            }

            DB::beginTransaction();
            try {
                $member = Member::create([
                    'club_id'            => $clubId,
                    'membership_type_id' => $membershipType->id,
                    'member_code'        => $code,
                    'name'               => $name,
                    'email'              => null,
                    'phone'              => $phone ?: null,
                    'address'            => trim($row['address'] ?? '') ?: null,
                    'status'             => 'active',
                ]);

                MembershipFormDetail::create([
                    'member_id'          => $member->id,
                    'membership_type_id' => $membershipType->id,
                    'details'            => [
                        // Old: blood group was always null
                        // 'blood_grp'          => null,
                        'blood_grp'          => trim($row['blood_group'] ?? '') ?: null,
                        'spouse_name'        => trim($row['spouse_name'] ?? '') ?: null,
                        'spouse_member_code' => trim($row['spouse_member_code'] ?? '') ?: null,
                        'spouse_email'       => null,
                        'spouse_phone'       => null,
                        'spouse_blood_grp'   => null,
                        'spouse_address'     => null,
                        'spouse_image'       => null,
                        'dob'                => $dob,
                        'doa'                => $doa,
                        'exempted'           => $isExempted, // true / false
                    ],
                ]);

                $purchaseHistory = MembershipPurchaseHistory::create([
                    'club_id'                 => $clubId,
                    'member_id'               => $member->id,
                    'membership_type_id'      => $membershipType->id,
                    'membership_plan_type_id' => $plan->id,
                    'fee'                     => $fee,
                    'fine_amount'             => 0,
                    'net_amount'              => $netAmount,
                    'start_date'              => $startDate,
                    'expiry_date'             => $expiryDate,
                    'status'                  => 'active',
                ]);

                PaymentHistory::create([
                    'member_id'                      => $member->id,
                    'club_id'                        => $clubId,
                    'purpose'                        => 'plan_purchase',
                    'membership_purchase_history_id' => $purchaseHistory->id,
                    'wallet_transaction_id'          => null,
                    'mr_no'                          => generateMrNo(),
                    'bill_no'                        => generateBillNo(),
                    'ac_head'                        => null,
                    'taxable_amount'                 => $fee,
                    'gst_percentage'                 => $gstPercentage,
                    'gst_amount'                     => $gstAmount,
                    'net_amount'                     => $netAmount,
                    'payment_mode'                   => $this->option('payment-mode'),
                    'payment_status'                 => 'success',
                    // Old: no bank
                    // 'bank_id'                        => null,
                    'bank_id'                        => 2, // static: INDIAN BANK (banks.id = 2) for bulk import
                    'remarks'                        => 'Imported from old system (bulk import)',
                ]);

                Wallet::create([
                    'member_id'       => $member->id,
                    'current_balance' => 0,
                ]);

                //--Action approval start
                    // ActionApproval::create([
                    //     'club_id'                 => $clubId,
                    //     'module'                  => 'member_create',
                    //     'action_type'             => 'create',
                    //     'entity_model'            => 'Member',
                    //     'membership_type_id'      => $membershipType->id,
                    //     'entity_id'               => $member->id,
                    //     'maker_user_id'           => $user->id,
                    //     'checker_user_id'         => $user->id,
                    //     'status'                  => 'approved',
                    //     'approved_or_rejected_at' => now(),
                    //     'request_payload'         => json_encode([
                    //         'source'                  => 'bulk_import',
                    //         'name'                    => $name,
                    //         'phone'                   => $phone,
                    //         'address'                 => $row['address'] ?? null,
                    //         'spouse_name'             => $row['spouse_name'] ?? null,
                    //         'spouse_member_code'      => $row['spouse_member_code'] ?? null,
                    //         'membership_plan_type_id' => $plan->id,
                    //         'taxable_amount'          => $fee,
                    //         'gstPercentage'           => $gstPercentage,
                    //         'payment_mode'            => $this->option('payment-mode'),
                    //     ]),
                    // ]);
                //--Action approval end

                DB::commit();
                $this->line("DONE  {$code} {$name} (member id {$member->id})");
                $imported++;
            } catch (\Throwable $e) {
                DB::rollBack();
                $failed[] = "Line {$lineNo} ({$code} {$name}): " . $e->getMessage();
                $this->error("FAIL  {$code} {$name}: " . $e->getMessage());
            }
        }

        // Old: test mode always rolled back
        // // ── Test mode: undo everything inserted above ──
        // if ($testMode) {
        //     DB::rollBack();
        //     $this->warn('[TEST MODE] All inserted rows have been rolled back. Nothing was saved.');
        // }

        // ── Test mode: ask to commit (save permanently) or roll back ──
        if ($testMode) {
            $choice = $this->choice(
                '[TEST MODE] Rows are inserted but not saved yet. What do you want to do?',
                ['rollback', 'commit'],
                0
            );

            if ($choice === 'commit') {
                DB::commit();
                $this->info('[TEST MODE] Committed. Rows are saved permanently.');
            } else {
                DB::rollBack();
                $this->warn('[TEST MODE] Rolled back. Nothing was saved.');
            }
        }

        // ── 5. Summary ──
        $this->newLine();
        $this->info(($this->option('dry-run') ? 'Would import: ' : 'Imported: ') . $imported);
        $this->info('Skipped (already exist): ' . $skipped);
        $this->info('Failed: ' . count($failed));

        if ($failed) {
            $logPath = storage_path('logs/import_club_members_' . now()->format('Ymd_His') . '.log');
            file_put_contents($logPath, implode(PHP_EOL, $failed) . PHP_EOL);
            $this->warn('Failed rows saved to: ' . $logPath);
        }

        Auth::logout();
        return self::SUCCESS;
    }

    /**
     * Mobile from the "phone" column. If empty, fall back to the first landline
     * from "phone_original" (max 30 chars, the members.phone column size).
     */
    private function normalizeDate(string $value): ?string
    {
        /*
         * DOB / DOA from the Excel.
         * - "dd/mm/yyyy"  -> "yyyy-mm-dd"
         * - "yyyy" only   -> kept as "yyyy"
         * - anything else -> kept exactly as written (e.g. typos in the source)
         * - empty         -> null
         */
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $value, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return "{$m[3]}-{$m[2]}-{$m[1]}";
        }

        return $value;
    }

    private function pickPhone(string $phone, string $original): string
    {
        $phone = trim($phone);
        if ($phone !== '') {
            return mb_substr($phone, 0, 30);
        }

        $original = trim($original);
        if ($original === '') {
            return '';
        }

        $first = trim(explode('/', $original)[0]);
        $first = trim(preg_replace('/\((M|L)\)/i', '', $first));

        return mb_substr($first, 0, 30);
    }

    /**
     * Reads a UTF-8 CSV with a header row. Returns [lineNo => [column => value]].
     */
    private function readCsv(string $path): ?array
    {
        $fullPath = file_exists($path) ? $path : base_path($path);
        if (!file_exists($fullPath)) {
            $this->error('File not found: ' . $path);
            return null;
        }

        $handle = fopen($fullPath, 'r');
        $header = fgetcsv($handle);
        if (!$header) {
            $this->error('CSV is empty.');
            return null;
        }
        // Remove UTF-8 BOM and spaces from header names
        $header = array_map(fn ($h) => trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h)), $header);

        foreach (['member_code', 'name'] as $required) {
            if (!in_array($required, $header, true)) {
                $this->error("CSV must have a '{$required}' column. Found: " . implode(', ', $header));
                return null;
            }
        }

        $rows   = [];
        $lineNo = 1;
        while (($data = fgetcsv($handle)) !== false) {
            $lineNo++;
            if (count(array_filter($data, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue; // blank line
            }
            $data = array_pad($data, count($header), '');
            $rows[$lineNo] = array_combine($header, array_slice($data, 0, count($header)));
        }
        fclose($handle);

        return $rows;
    }
}