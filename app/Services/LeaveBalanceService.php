<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\Settings;
use App\Libraries\Uuid;
use CodeIgniter\Database\BaseConnection;
use DateInterval;
use DatePeriod;
use DateTimeImmutable;

/**
 * Perhitungan hari kerja (tanpa akhir pekan & hari libur), cek bentrok,
 * validasi masa kerja, serta pemotongan & pengembalian saldo cuti.
 */
class LeaveBalanceService
{
    public function __construct(
        private readonly BaseConnection $db,
        private readonly Settings $settings,
    ) {
    }

    /**
     * Hitung jumlah hari kerja inklusif antara startDate..endDate
     * dengan mengecualikan hari non-kerja (payroll_settings.work_days) dan tabel holidays.
     */
    public function countWorkingDays(string $startDate, string $endDate): float
    {
        $start = new DateTimeImmutable($startDate);
        $end   = new DateTimeImmutable($endDate);

        if ($end < $start) {
            return 0.0;
        }

        $workDays = array_map('intval', (array) $this->settings->get('work_days', $startDate));
        $holidays = array_column(
            $this->db->table('holidays')
                ->select('holiday_date')
                ->where('holiday_date >=', $startDate)
                ->where('holiday_date <=', $endDate)
                ->get()->getResultArray(),
            'holiday_date',
        );
        $holidaySet = array_flip($holidays);

        $count  = 0;
        $period = new DatePeriod($start, new DateInterval('P1D'), $end->modify('+1 day'));

        foreach ($period as $day) {
            $isoDow = (int) $day->format('N'); // 1=Senin .. 7=Minggu
            $ymd    = $day->format('Y-m-d');
            if (in_array($isoDow, $workDays, true) && ! isset($holidaySet[$ymd])) {
                $count++;
            }
        }

        return (float) $count;
    }

    /**
     * Tentukan tipe hari lembur (WORKDAY / WEEKLY_REST / HOLIDAY).
     */
    public function overtimeDayType(string $workDate): string
    {
        $isHoliday = $this->db->table('holidays')->where('holiday_date', $workDate)->countAllResults() > 0;
        if ($isHoliday) {
            return 'HOLIDAY';
        }

        $workDays = array_map('intval', (array) $this->settings->get('work_days', $workDate));
        $isoDow   = (int) (new DateTimeImmutable($workDate))->format('N');

        return in_array($isoDow, $workDays, true) ? 'WORKDAY' : 'WEEKLY_REST';
    }

    /**
     * Cek apakah ada pengajuan cuti/izin/sakit lain (PENDING/APPROVED/NEED_REVISION) yang bertabrakan.
     */
    public function hasOverlap(string $employeeId, string $startDate, string $endDate, ?string $excludeRequestId = null): bool
    {
        $b = $this->db->table('requests')
            ->where('employee_id', $employeeId)
            ->whereIn('kind', ['LEAVE', 'PERMIT', 'SICK'])
            ->whereIn('status', ['PENDING', 'NEED_REVISION', 'APPROVED'])
            ->where('start_date <=', $endDate)
            ->where('end_date >=', $startDate);

        if ($excludeRequestId !== null) {
            $b->where('id !=', $excludeRequestId);
        }

        return $b->countAllResults() > 0;
    }

    /**
     * Pastikan baris saldo untuk tahun terkait ada; kembalikan sisa hari.
     *
     * @return array{id: string, quota: float, used: float, carried: float, remaining: float}
     */
    public function getBalance(string $employeeId, string $leaveTypeId, int $year): array
    {
        $row = $this->db->table('leave_balances')
            ->where('employee_id', $employeeId)
            ->where('leave_type_id', $leaveTypeId)
            ->where('year', $year)
            ->get()->getRowArray();

        if ($row === null) {
            $lt    = $this->db->table('leave_types')->where('id', $leaveTypeId)->get()->getRowArray();
            $quota = (float) ($lt['default_quota_days'] ?? 0);
            $id    = Uuid::v4();

            $this->db->table('leave_balances')->insert([
                'id'            => $id,
                'employee_id'   => $employeeId,
                'leave_type_id' => $leaveTypeId,
                'year'          => $year,
                'quota'         => $quota,
                'used'          => 0.0,
                'carried'       => 0.0,
            ]);

            return ['id' => $id, 'quota' => $quota, 'used' => 0.0, 'carried' => 0.0, 'remaining' => $quota];
        }

        $quota   = (float) $row['quota'];
        $used    = (float) $row['used'];
        $carried = (float) $row['carried'];

        return [
            'id'        => $row['id'],
            'quota'     => $quota,
            'used'      => $used,
            'carried'   => $carried,
            'remaining' => max(0.0, $quota + $carried - $used),
        ];
    }

    /**
     * Validasi kelayakan masa kerja & kecukupan saldo (tanpa memotong saldo).
     */
    public function validateEligibility(string $employeeId, array $leaveType, string $startDate, float $totalDays): ?string
    {
        $minMonths = (int) ($leaveType['min_service_months'] ?? 0);
        if ($minMonths > 0) {
            $emp = $this->db->table('employees')->select('join_date')->where('id', $employeeId)->get()->getRowArray();
            if ($emp !== null && ! empty($emp['join_date'])) {
                $eligibleDate = (new DateTimeImmutable($emp['join_date']))->modify("+{$minMonths} months");
                if (new DateTimeImmutable($startDate) < $eligibleDate) {
                    return sprintf(
                        '%s hanya dapat diajukan setelah masa kerja %d bulan (mulai %s).',
                        $leaveType['name'],
                        $minMonths,
                        $eligibleDate->format('d M Y'),
                    );
                }
            }
        }

        if ((bool) $leaveType['deducts_balance']) {
            $year = (int) substr($startDate, 0, 4);
            $bal  = $this->getBalance($employeeId, $leaveType['id'], $year);
            if ($totalDays > $bal['remaining']) {
                return sprintf(
                    'Saldo %s tidak mencukupi (tersisa %s hari, diajukan %s hari).',
                    $leaveType['name'],
                    number_format($bal['remaining'], 1, ',', '.'),
                    number_format($totalDays, 1, ',', '.'),
                );
            }
        }

        return null;
    }

    /**
     * Potong saldo (dipanggil di dalam transaksi saat status menjadi APPROVED).
     * Mengunci baris dengan SELECT ... FOR UPDATE.
     */
    public function deductLocked(string $employeeId, string $leaveTypeId, int $year, float $days): bool
    {
        $bal = $this->getBalance($employeeId, $leaveTypeId, $year);
        $row = $this->db->query('SELECT * FROM leave_balances WHERE id = ? FOR UPDATE', [$bal['id']])->getRowArray();

        if ($row === null) {
            return false;
        }

        $remaining = (float) $row['quota'] + (float) $row['carried'] - (float) $row['used'];
        if ($days > $remaining) {
            return false;
        }

        $newUsed = round((float) $row['used'] + $days, 1);
        $this->db->table('leave_balances')->where('id', $row['id'])->update(['used' => $newUsed]);

        return true;
    }

    /**
     * Kembalikan saldo saat pengajuan APPROVED dibatalkan (dipanggil di dalam transaksi).
     */
    public function restoreLocked(string $employeeId, string $leaveTypeId, int $year, float $days): void
    {
        $row = $this->db->query(
            'SELECT * FROM leave_balances WHERE employee_id = ? AND leave_type_id = ? AND year = ? FOR UPDATE',
            [$employeeId, $leaveTypeId, $year],
        )->getRowArray();

        if ($row === null) {
            return;
        }

        $newUsed = max(0.0, round((float) $row['used'] - $days, 1));
        $this->db->table('leave_balances')->where('id', $row['id'])->update(['used' => $newUsed]);
    }
}
