<?php

declare(strict_types=1);

namespace Manuxi\SuluExtendedAccountBundle\Twig;

use Doctrine\ORM\EntityManagerInterface;
use Manuxi\SuluExtendedAccountBundle\Entity\Account;
use Sulu\Bundle\ContactBundle\Entity\AccountInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Opening hours in Twig. All functions work with the time zone of PHP (date.timezone) on the server.
 */
class ExtendedAccountTwigExtension extends AbstractExtension
{
    private const DAY_MAP = [
        1 => 'monday',
        2 => 'tuesday',
        3 => 'wednesday',
        4 => 'thursday',
        5 => 'friday',
        6 => 'saturday',
        7 => 'sunday',
    ];

    private EntityManagerInterface $entityManager;

    public function __construct(EntityManagerInterface $entityManager)
    {
        $this->entityManager = $entityManager;
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('is_open_now', [$this, 'isOpenNow']),
            new TwigFunction('get_business_hours', [$this, 'getBusinessHours']),
            new TwigFunction('get_today_hours', [$this, 'getTodayHours']),
            new TwigFunction('is_holiday', [$this, 'isHoliday']),
        ];
    }

    public function isOpenNow(int $accountId): bool
    {
        $account = $this->findAccount($accountId);
        if (!$account) {
            return false;
        }

        $now = $this->now();

        if ($this->isNonWorkingDay($now, $account)) {
            return false;
        }

        $dayConfig = $this->getDayConfig($account, $now);
        if (null === $dayConfig || !($dayConfig['enabled'] ?? false)) {
            return false;
        }

        // a slot "09:00"–"18:00" is open from 09:00 up to, but not including, 18:00
        $currentTime = $now->format('H:i');
        foreach ($dayConfig['slots'] ?? [] as $slot) {
            $start = $slot['start'] ?? '';
            $end = $slot['end'] ?? '';
            if ($start && $end && $currentTime >= $start && $currentTime < $end) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, array{enabled: bool, break: bool, slots: array<array{start: string, end: string}>}>
     */
    public function getBusinessHours(int $accountId): array
    {
        $account = $this->findAccount($accountId);
        if (!$account) {
            return [];
        }

        return $account->getBusinessHours() ?? [];
    }

    /**
     * The hours of today. On a public holiday or during company holidays the day is closed: "enabled" is false and
     * "holiday" is true (the slots stay as configured for the weekday).
     *
     * @return array{enabled: bool, break: bool, slots: array<array{start: string, end: string}>, holiday: bool}|null
     */
    public function getTodayHours(int $accountId): ?array
    {
        $account = $this->findAccount($accountId);
        if (!$account) {
            return null;
        }

        $now = $this->now();
        $dayConfig = $this->getDayConfig($account, $now);
        $holiday = $this->isNonWorkingDay($now, $account);

        if (null === $dayConfig) {
            return $holiday ? ['enabled' => false, 'break' => false, 'slots' => [], 'holiday' => true] : null;
        }

        if ($holiday) {
            $dayConfig['enabled'] = false;
        }
        $dayConfig['holiday'] = $holiday;

        return $dayConfig;
    }

    public function isHoliday(int $accountId): bool
    {
        $account = $this->findAccount($accountId);
        if (!$account) {
            return false;
        }

        return $this->isNonWorkingDay($this->now(), $account);
    }

    /**
     * The current time; a method of its own so that tests can fix it.
     */
    protected function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable();
    }

    /**
     * @return array{enabled: bool, break: bool, slots: array<array{start: string, end: string}>}|null
     */
    private function getDayConfig(Account $account, \DateTimeInterface $date): ?array
    {
        $dayKey = self::DAY_MAP[(int) $date->format('N')] ?? null;
        $businessHours = $account->getBusinessHours();
        if (null === $dayKey || !$businessHours || !isset($businessHours[$dayKey])) {
            return null;
        }

        return $businessHours[$dayKey];
    }

    private function isNonWorkingDay(\DateTimeInterface $date, Account $account): bool
    {
        return $this->isPublicHoliday($date->format('Y-m-d'), $account) || $this->isCompanyHoliday($date, $account);
    }

    /**
     * Public holidays are stored with their date of the year selected in the admin; they count on exactly that date.
     */
    private function isPublicHoliday(string $dateStr, Account $account): bool
    {
        $publicHolidays = $account->getPublicHolidays();
        if (!$publicHolidays || empty($publicHolidays['holidays'])) {
            return false;
        }

        foreach ($publicHolidays['holidays'] as $holiday) {
            if (($holiday['enabled'] ?? false) && ($holiday['date'] ?? '') === $dateStr) {
                return true;
            }
        }

        return false;
    }

    private function isCompanyHoliday(\DateTimeInterface $date, Account $account): bool
    {
        $holidayDates = $account->getHolidayDates();
        if (!$holidayDates) {
            return false;
        }

        $dateStr = $date->format('Y-m-d');

        foreach ($holidayDates as $period) {
            $start = $period['start'] ?? '';
            $end = $period['end'] ?? '';

            if (!$start || !$end) {
                continue;
            }

            if ($period['recurring'] ?? false) {
                $startDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $start);
                $endDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $end);

                if (!$startDate || !$endDate) {
                    continue;
                }

                if ($this->isInRecurringPeriod($date->format('m-d'), $startDate->format('m-d'), $endDate->format('m-d'))) {
                    return true;
                }
            } elseif ($dateStr >= $start && $dateStr <= $end) {
                return true;
            }
        }

        return false;
    }

    /**
     * A yearly period by month and day; one that ends before it starts (24.12. to 02.01.) spans the turn of the year.
     */
    private function isInRecurringPeriod(string $monthDay, string $startMonthDay, string $endMonthDay): bool
    {
        if ($startMonthDay <= $endMonthDay) {
            return $monthDay >= $startMonthDay && $monthDay <= $endMonthDay;
        }

        return $monthDay >= $startMonthDay || $monthDay <= $endMonthDay;
    }

    private function findAccount(int $accountId): ?Account
    {
        $account = $this->entityManager->getRepository(AccountInterface::class)->find($accountId);

        if (!$account instanceof Account) {
            return null;
        }

        return $account;
    }
}
