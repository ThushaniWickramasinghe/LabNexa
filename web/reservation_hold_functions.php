
<?php
/* LabNexa temporary equipment-hold helpers. Include after function.php. */

if (!function_exists('labnexaReleaseExpiredEquipmentHolds')) {
    function labnexaReleaseExpiredEquipmentHolds(mysqli $db): void
    {
        /*
         * Release equipment belonging to expired temporary holds.
         *
         * Preserve active reservations and live holds.
         * If maintenance is In Progress, restore the equipment to
         * Under Maintenance instead of Available.
         * Only modify equipment currently marked Reserved.
         */

        $sql = "
            UPDATE equipment e
            SET e.AvailabilityStatus = CASE
                WHEN EXISTS (
                    SELECT 1
                    FROM maintenance m
                    WHERE m.EquipmentId = e.EquipmentId
                      AND m.Status = 'In Progress'
                )
                THEN 'Under Maintenance'
                ELSE 'Available'
            END
            WHERE e.AvailabilityStatus = 'Reserved'

              AND EXISTS (
                  SELECT 1
                  FROM equipment_reservation_holds expired_hold
                  WHERE expired_hold.EquipmentId = e.EquipmentId
                    AND expired_hold.ExpiresAt <= NOW()
              )

              AND NOT EXISTS (
                  SELECT 1
                  FROM reservations r
                  WHERE r.EquipmentId = e.EquipmentId
                    AND r.Status IN (
                        'Pending',
                        'Approved',
                        'Handed Over',
                        'Overdue'
                    )
              )

              AND NOT EXISTS (
                  SELECT 1
                  FROM equipment_reservation_holds active_hold
                  WHERE active_hold.EquipmentId = e.EquipmentId
                    AND active_hold.ExpiresAt > NOW()
              )
        ";

        if (!$db->query($sql)) {
            throw new RuntimeException(
                'Unable to release expired equipment holds: ' . $db->error
            );
        }

        // Remove expired hold tokens even when equipment remains unavailable.
        if (!$db->query("
            DELETE FROM equipment_reservation_holds
            WHERE ExpiresAt <= NOW()
        ")) {
            throw new RuntimeException(
                'Unable to remove expired equipment holds: ' . $db->error
            );
        }
    }
}

if (!function_exists('labnexaReservationDateValid')) {
    function labnexaReservationDateValid(string $value): bool
    {
        $date = DateTime::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value;
    }
}

if (!function_exists('labnexaReservationTimeValid')) {
    function labnexaReservationTimeValid(string $value): bool
    {
        $time = DateTime::createFromFormat('!H:i', $value);

        return $time && $time->format('H:i') === $value;
    }
}

if (!function_exists('labnexaOperatingHoursForDate')) {
    function labnexaOperatingHoursForDate(
        string $date,
        array $operatingDays
    ): array {
        if (isset($operatingDays[$date])) {
            $item = $operatingDays[$date];

            if ($item['type'] === 'Closed') {
                return [
                    'open' => false,
                    'start' => null,
                    'end' => null
                ];
            }

            return [
                'open' => true,
                'start' => $item['open'],
                'end' => $item['close']
            ];
        }

        $day = new DateTimeImmutable(
            $date,
            new DateTimeZone('Asia/Colombo')
        );

        if ((int)$day->format('N') === 7) {
            return [
                'open' => false,
                'start' => null,
                'end' => null
            ];
        }

        return [
            'open' => true,
            'start' => '07:30',
            'end' => '17:00'
        ];
    }
}

if (!function_exists('labnexaWorkingDaysCount')) {
    function labnexaWorkingDaysCount(
        string $startDate,
        string $endDate,
        array $operatingDays
    ): int {
        $start = new DateTimeImmutable(
            $startDate,
            new DateTimeZone('Asia/Colombo')
        );

        $end = new DateTimeImmutable(
            $endDate,
            new DateTimeZone('Asia/Colombo')
        );

        if ($end < $start) {
            return 0;
        }

        $count = 0;

        for ($d = $start; $d <= $end; $d = $d->modify('+1 day')) {
            if (
                labnexaOperatingHoursForDate(
                    $d->format('Y-m-d'),
                    $operatingDays
                )['open']
            ) {
                $count++;
            }
        }

        return $count;
    }
}

if (!function_exists('labnexaLatestPickupDate')) {
    function labnexaLatestPickupDate(
        string $today,
        array $operatingDays
    ): string {
        $d = new DateTimeImmutable(
            $today,
            new DateTimeZone('Asia/Colombo')
        );

        $count = 0;

        for ($i = 0; $i < 90; $i++) {
            $d = $d->modify('+1 day');

            if (
                labnexaOperatingHoursForDate(
                    $d->format('Y-m-d'),
                    $operatingDays
                )['open']
            ) {
                if (++$count === 3) {
                    return $d->format('Y-m-d');
                }
            }
        }

        return $d->format('Y-m-d');
    }
}
