<?php

namespace App\Enums;

enum WheelOfFortuneType: string
{
    /**
     * Reducere procentuală aplicată sumei totale a rezervării.
     */
    case PERCENTAGE_DISCOUNT = 'percentage_discount';

    /**
     * Reducere cu o valoare fixă din totalul rezervării.
     */
    case FIXED_DISCOUNT = 'fixed_discount';

    /**
     * Adaugă o zi suplimentară de închiriere fără costuri adiționale.
     */
    case EXTRA_RENTAL_DAY = 'extra_rental_day';

    /**
     * Oferă un upgrade gratuit la o clasă superioară de vehicul, dacă este disponibil.
     */
    case VEHICLE_UPGRADE = 'vehicle_upgrade';

    /**
     * Nu se acordă premiu, participantul poate încerca din nou.
     */
    case TRY_AGAIN = 'try_again';

    /**
     * Include un serviciu suplimentar (de exemplu, GPS, scaun copil, asigurare).
     */
    case EXTRA_SERVICE = 'extra_service';

    /**
     * Acordă un voucher valoric ce poate fi folosit la o viitoare rezervare.
     */
    case VOUCHER = 'voucher';

    /**
     * Pentru alte tipuri de premii personalizate.
     */
    case OTHER = 'other';

    public function label(): string
    {
        return match ($this) {
            self::PERCENTAGE_DISCOUNT => 'Reducere procentuală',
            self::FIXED_DISCOUNT => 'Reducere fixă',
            self::EXTRA_RENTAL_DAY => 'Zi suplimentară',
            self::VEHICLE_UPGRADE => 'Upgrade vehicul',
            self::TRY_AGAIN => 'Mai încearcă',
            self::EXTRA_SERVICE => 'Serviciu extra',
            self::VOUCHER => 'Voucher',
            self::OTHER => 'Alt tip',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::PERCENTAGE_DISCOUNT => 'Aplică un procent de reducere din valoarea totală a rezervării.',
            self::FIXED_DISCOUNT => 'Scade o sumă fixă din totalul de plată.',
            self::EXTRA_RENTAL_DAY => 'Adaugă o zi în plus de utilizare a mașinii fără costuri.',
            self::VEHICLE_UPGRADE => 'Permite trecerea la o clasă superioară de vehicul, în limita disponibilității.',
            self::TRY_AGAIN => 'Nu se acordă premiu, dar participantul poate relua rotirea.',
            self::EXTRA_SERVICE => 'Include un serviciu suplimentar gratuit (GPS, scaun copil, asigurare etc.).',
            self::VOUCHER => 'Generează un voucher valoric ce poate fi folosit ulterior.',
            self::OTHER => 'Premiu personalizat definit de administrator.',
        };
    }

    /**
     * Returnează o listă mapată valoare => etichetă pentru UI sau mesaje de validare.
     */
    public static function labels(): array
    {
        $labels = [];

        foreach (self::cases() as $case) {
            $labels[$case->value] = $case->label();
        }

        return $labels;
    }

    /**
     * Valorile brute stocate, utile pentru reguli de validare sau select-uri.
     */
    public static function values(): array
    {
        return array_map(static fn (self $case) => $case->value, self::cases());
    }

    /**
     * Metadate expuse clienților (value, label, description).
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[] = [
                'value' => $case->value,
                'label' => $case->label(),
                'description' => $case->description(),
            ];
        }

        return $options;
    }
}
