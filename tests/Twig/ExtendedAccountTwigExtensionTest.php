<?php

declare(strict_types=1);

namespace Manuxi\SuluExtendedAccountBundle\Tests\Twig;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Manuxi\SuluExtendedAccountBundle\Entity\Account;
use Manuxi\SuluExtendedAccountBundle\Twig\ExtendedAccountTwigExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ExtendedAccountTwigExtensionTest extends TestCase
{
    private Account $account;

    protected function setUp(): void
    {
        $this->account = new Account();
        $this->account->setBusinessHours([
            'monday' => ['enabled' => true, 'break' => true, 'slots' => [['start' => '09:00', 'end' => '12:00'], ['start' => '13:00', 'end' => '18:00']]],
            'tuesday' => ['enabled' => true, 'break' => false, 'slots' => [['start' => '09:00', 'end' => '18:00']]],
            'wednesday' => ['enabled' => true, 'break' => false, 'slots' => [['start' => '09:00', 'end' => '18:00']]],
            'thursday' => ['enabled' => true, 'break' => false, 'slots' => [['start' => '09:00', 'end' => '18:00']]],
            'friday' => ['enabled' => true, 'break' => false, 'slots' => [['start' => '09:00', 'end' => '18:00']]],
            'saturday' => ['enabled' => false, 'break' => false, 'slots' => []],
        ]);
    }

    private function extensionAt(string $now): ExtendedAccountTwigExtension
    {
        $repository = $this->createMock(EntityRepository::class);
        $repository->method('find')->willReturnCallback(fn ($id) => 1 === $id ? $this->account : null);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($repository);

        return new class($entityManager, new \DateTimeImmutable($now)) extends ExtendedAccountTwigExtension {
            public function __construct(EntityManagerInterface $entityManager, private readonly \DateTimeImmutable $fixedNow)
            {
                parent::__construct($entityManager);
            }

            protected function now(): \DateTimeImmutable
            {
                return $this->fixedNow;
            }
        };
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function openingTimes(): iterable
    {
        yield 'before opening' => ['2026-12-08 08:59', false];  // Tuesday
        yield 'at opening' => ['2026-12-08 09:00', true];
        yield 'last minute' => ['2026-12-08 17:59', true];
        yield 'at closing time' => ['2026-12-08 18:00', false];
        yield 'lunch break' => ['2026-12-07 12:30', false];      // Monday
        yield 'after the break' => ['2026-12-07 13:00', true];
        yield 'closed day' => ['2026-12-12 10:00', false];       // Saturday
        yield 'no hours for the day' => ['2026-12-13 10:00', false]; // Sunday
    }

    /**
     * @dataProvider openingTimes
     */
    #[DataProvider('openingTimes')]
    public function testIsOpenNow(string $now, bool $open): void
    {
        $this->assertSame($open, $this->extensionAt($now)->isOpenNow(1));
    }

    public function testUnknownAccount(): void
    {
        $extension = $this->extensionAt('2026-12-08 10:00');

        $this->assertFalse($extension->isOpenNow(2));
        $this->assertNull($extension->getTodayHours(2));
        $this->assertFalse($extension->isHoliday(2));
        $this->assertSame([], $extension->getBusinessHours(2));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function turnOfTheYear(): iterable
    {
        yield 'day before' => ['2026-12-23 10:00', false];
        yield 'first day' => ['2026-12-24 10:00', true];
        yield 'new year' => ['2027-01-01 10:00', true];
        yield 'last day' => ['2027-01-02 10:00', true];
        yield 'day after' => ['2027-01-04 10:00', false];
        yield 'one year later' => ['2027-12-28 10:00', true];
        yield 'summer' => ['2027-07-01 10:00', false];
    }

    /**
     * @dataProvider turnOfTheYear
     */
    #[DataProvider('turnOfTheYear')]
    public function testRecurringCompanyHolidaysOverTheTurnOfTheYear(string $now, bool $holiday): void
    {
        $this->account->setHolidayDates([
            ['start' => '2026-12-24', 'end' => '2027-01-02', 'recurring' => true, 'description' => 'Between the years'],
        ]);

        $extension = $this->extensionAt($now);

        $this->assertSame($holiday, $extension->isHoliday(1));
        if ($holiday) {
            $this->assertFalse($extension->isOpenNow(1));
        }
    }

    public function testRecurringCompanyHolidaysWithinAYear(): void
    {
        $this->account->setHolidayDates([
            ['start' => '2025-08-01', 'end' => '2025-08-14', 'recurring' => true],
        ]);

        $this->assertTrue($this->extensionAt('2026-08-01 10:00')->isHoliday(1));
        $this->assertTrue($this->extensionAt('2026-08-14 10:00')->isHoliday(1));
        $this->assertFalse($this->extensionAt('2026-08-15 10:00')->isHoliday(1));
        $this->assertFalse($this->extensionAt('2026-07-31 10:00')->isHoliday(1));
    }

    public function testOneOffCompanyHolidaysCountOnlyInTheirYear(): void
    {
        $this->account->setHolidayDates([
            ['start' => '2026-12-24', 'end' => '2027-01-02', 'recurring' => false],
        ]);

        $this->assertTrue($this->extensionAt('2026-12-30 10:00')->isHoliday(1));
        $this->assertFalse($this->extensionAt('2027-12-30 10:00')->isHoliday(1));
    }

    public function testPublicHolidayCountsOnItsDateOnly(): void
    {
        $this->account->setPublicHolidays([
            'country' => 'DE',
            'year' => 2026,
            'holidays' => [
                ['date' => '2026-12-25', 'name' => 'Christmas Day', 'enabled' => true],
                ['date' => '2026-12-08', 'name' => 'Switched off', 'enabled' => false],
            ],
        ]);

        $this->assertTrue($this->extensionAt('2026-12-25 10:00')->isHoliday(1));
        $this->assertFalse($this->extensionAt('2026-12-25 10:00')->isOpenNow(1));
        $this->assertFalse($this->extensionAt('2026-12-08 10:00')->isHoliday(1));
        $this->assertTrue($this->extensionAt('2026-12-08 10:00')->isOpenNow(1));
    }

    public function testTodayHoursOnAWorkingDay(): void
    {
        $today = $this->extensionAt('2026-12-08 10:00')->getTodayHours(1);

        $this->assertTrue($today['enabled']);
        $this->assertFalse($today['holiday']);
        $this->assertSame([['start' => '09:00', 'end' => '18:00']], $today['slots']);
    }

    public function testTodayHoursOnAHolidayAreClosed(): void
    {
        $this->account->setHolidayDates([['start' => '2026-12-24', 'end' => '2027-01-02', 'recurring' => true]]);

        $today = $this->extensionAt('2026-12-29 10:00')->getTodayHours(1); // Tuesday

        $this->assertFalse($today['enabled']);
        $this->assertTrue($today['holiday']);
    }

    public function testTodayHoursOnAHolidayWithoutHoursForTheDay(): void
    {
        $this->account->setHolidayDates([['start' => '2026-12-24', 'end' => '2027-01-02', 'recurring' => true]]);

        $this->assertSame(
            ['enabled' => false, 'break' => false, 'slots' => [], 'holiday' => true],
            $this->extensionAt('2026-12-27 10:00')->getTodayHours(1), // Sunday
        );
        $this->assertNull($this->extensionAt('2026-12-20 10:00')->getTodayHours(1)); // Sunday, no holiday
    }
}
