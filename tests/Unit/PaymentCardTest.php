<?php

declare(strict_types=1);

use Capibr\Core\Contracts\DocumentMeta;
use Capibr\Core\Contracts\ReasonCode;
use Capibr\Core\Exceptions\ValidationException;
use Capibr\PaymentCard\PaymentCard;

/**
 * Acrescenta o dígito verificador do Luhn a $body. Escrito sem depender do validador,
 * então conferir que o resultado é válido também confere o Luhn do próprio validador.
 */
function paymentCardLuhn(string $body): string
{
    $sum = 0;
    $reversed = strrev($body);
    for ($i = 0, $n = strlen($reversed); $i < $n; $i++) {
        $d = $i % 2 === 0 ? (int) $reversed[$i] * 2 : (int) $reversed[$i];
        $sum += $d > 9 ? $d - 9 : $d;
    }

    return $body . ((10 - ($sum % 10)) % 10);
}

/** Completa um BIN num PAN de 16 dígitos: zeros até 15 dígitos e o dígito verificador no fim. */
function paymentCardPan(string $bin): string
{
    return paymentCardLuhn(str_pad($bin, 15, '0'));
}

describe(PaymentCard::class, function () {

    it('accepts Luhn-valid numbers (various lengths)', function () {
        expect((new PaymentCard('4111111111111111'))->isValid())->toBeTrue()
            ->and((new PaymentCard('5555555555554444'))->isValid())->toBeTrue()
            ->and((new PaymentCard('378282246310005'))->isValid())->toBeTrue()  // Amex, 15
            ->and((new PaymentCard('79927398713'))->isValid())->toBeTrue();     // clássico
    });

    it('ignores spaces and dashes before validating', function () {
        expect((new PaymentCard('4111-1111-1111-1111'))->isValid())->toBeTrue()
            ->and((new PaymentCard('4111 1111 1111 1111'))->isValid())->toBeTrue();
    });

    it('rejects a failed Luhn check with bad_check_digit', function () {
        expect((new PaymentCard('4111111111111112'))->validate()->reason)->toBe(ReasonCode::BadCheckDigit);
    });

    it('rejects out-of-range lengths with wrong_length', function () {
        expect((new PaymentCard('1234567'))->validate()->reason)->toBe(ReasonCode::WrongLength)       // 7
            ->and((new PaymentCard('12345678901234567890'))->validate()->reason)->toBe(ReasonCode::WrongLength) // 20
            ->and((new PaymentCard(''))->validate()->reason)->toBe(ReasonCode::WrongLength);
    });

    it('checks the length before the repeated digits', function () {
        expect((new PaymentCard('0000000'))->validate()->reason)->toBe(ReasonCode::WrongLength)
            ->and((new PaymentCard(str_repeat('0', 20)))->validate()->reason)->toBe(ReasonCode::WrongLength);
    });

    it('detects the brand via BIN (best-effort meta)', function () {
        expect((new PaymentCard('4111111111111111'))->validate()->meta?->brand)->toBe('visa')
            ->and((new PaymentCard('5555555555554444'))->validate()->meta?->brand)->toBe('mastercard')
            ->and((new PaymentCard('2223003122003222'))->validate()->meta?->brand)->toBe('mastercard') // série 2
            ->and((new PaymentCard('378282246310005'))->validate()->meta?->brand)->toBe('amex')
            ->and((new PaymentCard('6362970000457013'))->validate()->meta?->brand)->toBe('elo')
            ->and((new PaymentCard('6062825624254001'))->validate()->meta?->brand)->toBe('hipercard');
    });

    it('leaves brand null for a valid but unmapped BIN (e.g. Discover)', function () {
        $result = (new PaymentCard('6011111111111117'))->validate();
        expect($result->valid)->toBeTrue()
            ->and($result->meta)->toEqual(new DocumentMeta());
    });

    it('meta has the full fixed shape (all fields present, non-applicable ones null)', function () {
        expect((new PaymentCard('4111111111111111'))->validate()->meta)->toEqual(new DocumentMeta(brand: 'visa'));
    });

    it('rejects single-digit sequences with known_invalid (pass Luhn but not real PANs)', function () {
        expect((new PaymentCard('0000000000000000'))->validate()->reason)->toBe(ReasonCode::KnownInvalid)
            ->and((new PaymentCard('00000000'))->validate()->reason)->toBe(ReasonCode::KnownInvalid);
        for ($d = 0; $d <= 9; $d++) {
            foreach ([8, 16, 19] as $length) {
                expect((new PaymentCard(str_repeat((string) $d, $length)))->validate()->reason)->toBe(ReasonCode::KnownInvalid);
            }
        }
    });

    it('keeps a number where only some digits repeat', function () {
        expect((new PaymentCard('0000000018'))->isValid())->toBeTrue()
            ->and((new PaymentCard('1000000008'))->isValid())->toBeTrue()
            ->and((new PaymentCard('00000001'))->validate()->reason)->toBe(ReasonCode::BadCheckDigit);
    });

    it('validateOrFail() throws with the payment-card document prefix', function () {
        expect(fn () => (new PaymentCard('4111111111111112'))->validateOrFail())
            ->toThrow(ValidationException::class, 'payment-card: bad_check_digit');
    });

    it('validateOrFail() returns void when valid and carries the context when not', function () {
        expect((new PaymentCard('4111111111111111'))->validateOrFail())->toBeNull();
        try {
            (new PaymentCard('4111 1111 1111 1112'))->validateOrFail();
            $this->fail('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->document)->toBe('payment-card')
                ->and($e->reason)->toBe(ReasonCode::BadCheckDigit)
                ->and($e->normalized)->toBe('4111111111111112');
        }
    });

    /*
     * Um BIN por limite de cada faixa de BRAND_RULES: o primeiro e o último valor de cada
     * classe de caracteres. Uma classe estreitada ou negada deixa de casar com os próprios
     * limites, então estes casos fixam as faixas.
     */
    it('maps the first and last BIN of every brand range to its brand', function () {
        foreach ([
    ['401178', 'elo'],
    ['401179', 'elo'],
    ['431274', 'elo'],
    ['438935', 'elo'],
    ['451416', 'elo'],
    ['457393', 'elo'],
    ['457631', 'elo'],
    ['457632', 'elo'],
    ['504175', 'elo'],
    ['627780', 'elo'],
    ['636297', 'elo'],
    ['636368', 'elo'],
    ['506699', 'elo'],
    ['506700', 'elo'],
    ['506769', 'elo'],
    ['506770', 'elo'],
    ['506778', 'elo'],
    ['509000', 'elo'],
    ['509999', 'elo'],
    ['650031', 'elo'],
    ['650033', 'elo'],
    ['650035', 'elo'],
    ['650039', 'elo'],
    ['650040', 'elo'],
    ['650049', 'elo'],
    ['650050', 'elo'],
    ['650059', 'elo'],
    ['650405', 'elo'],
    ['650409', 'elo'],
    ['650410', 'elo'],
    ['650439', 'elo'],
    ['650485', 'elo'],
    ['650489', 'elo'],
    ['650490', 'elo'],
    ['650499', 'elo'],
    ['650500', 'elo'],
    ['650529', 'elo'],
    ['650530', 'elo'],
    ['650538', 'elo'],
    ['650541', 'elo'],
    ['650549', 'elo'],
    ['650550', 'elo'],
    ['650589', 'elo'],
    ['650590', 'elo'],
    ['650598', 'elo'],
    ['650700', 'elo'],
    ['650769', 'elo'],
    ['650770', 'elo'],
    ['650778', 'elo'],
    ['650810', 'elo'],
    ['650819', 'elo'],
    ['650820', 'elo'],
    ['650889', 'elo'],
    ['651652', 'elo'],
    ['651659', 'elo'],
    ['651660', 'elo'],
    ['651679', 'elo'],
    ['655000', 'elo'],
    ['655009', 'elo'],
    ['655010', 'elo'],
    ['655049', 'elo'],
    ['655050', 'elo'],
    ['655058', 'elo'],
    ['384100', 'hipercard'],
    ['384140', 'hipercard'],
    ['384160', 'hipercard'],
    ['606282', 'hipercard'],
    ['637095', 'hipercard'],
    ['637568', 'hipercard'],
    ['637599', 'hipercard'],
    ['637609', 'hipercard'],
    ['637612', 'hipercard'],
    ['340000', 'amex'],
    ['370000', 'amex'],
    ['400000', 'visa'],
    ['499999', 'visa'],
    ['510000', 'mastercard'],
    ['550000', 'mastercard'],
    ['222100', 'mastercard'],
    ['222900', 'mastercard'],
    ['223000', 'mastercard'],
    ['229900', 'mastercard'],
    ['230000', 'mastercard'],
    ['269900', 'mastercard'],
    ['270000', 'mastercard'],
    ['271900', 'mastercard'],
    ['272000', 'mastercard'],
            ] as [$bin, $brand]) {
            $result = (new PaymentCard(paymentCardPan($bin)))->validate();
            expect($result->valid)->toBeTrue()
                ->and($result->meta?->brand)->toBe($brand);
        }
    });

    /* Valores logo fora de cada faixa: nenhum deles é detectado como a bandeira vizinha. */
    it('leaves the BINs just outside each range unmapped', function () {
        foreach ([
    '506698',
    '506779',
    '508999',
    '650030',
    '650034',
    '650060',
    '650404',
    '650440',
    '650484',
    '650539',
    '650540',
    '650599',
    '650699',
    '650779',
    '650809',
    '650890',
    '651651',
    '651680',
    '654999',
    '655059',
    '384101',
    '637096',
    '330000',
    '350000',
    '500000',
    '560000',
    '222099',
    '272100',
    '280000',
    '300000',
            ] as $bin) {
            $result = (new PaymentCard(paymentCardPan($bin)))->validate();
            expect($result->valid)->toBeTrue()
                ->and($result->meta?->brand)->toBeNull();
        }
    });

    /*
     * Toda regra de BIN é ancorada no início. Um BIN que só aparece mais adiante no PAN não
     * pode decidir a bandeira.
     */
    it('ignores a BIN that appears after the start of the PAN', function () {
        foreach ([
    ['4401178', 'visa'],
    ['4627780', 'visa'],
    ['4506699', 'visa'],
    ['4509000', 'visa'],
    ['4650031', 'visa'],
    ['4650405', 'visa'],
    ['4650541', 'visa'],
    ['4651652', 'visa'],
    ['4384100', 'visa'],
    ['4340000', 'visa'],
            ] as [$prefix, $brand]) {
            expect((new PaymentCard(paymentCardPan($prefix)))->validate()->meta?->brand)->toBe($brand);
        }
    });

    it('leaves the brand null when a mastercard range appears mid-PAN', function () {
        // BIN da Discover: sem correspondência. O "51" no meio não pode torná-lo mastercard.
        $result = (new PaymentCard(paymentCardPan('6011510')))->validate();
        expect($result->valid)->toBeTrue()
            ->and($result->meta?->brand)->toBeNull();
        foreach (['60112221', '60112300', '60112710', '60112720'] as $inner) {
            expect((new PaymentCard(paymentCardPan($inner)))->validate()->meta?->brand)->toBeNull();
        }
    });

    it('accepts the shortest and longest ISO/IEC 7812 lengths', function () {
        expect((new PaymentCard('4111111111111111111'))->validate()->reason)->toBe(ReasonCode::BadCheckDigit) // 19, Luhn falha
            ->and((new PaymentCard('4111111111111111'))->isValid())->toBeTrue() // 16
            ->and((new PaymentCard('12345674'))->isValid())->toBeTrue() // 8, válido no Luhn
            ->and((new PaymentCard('123456740'))->validate()->reason)->toBe(ReasonCode::BadCheckDigit) // 9
            ->and((new PaymentCard(paymentCardLuhn('411111111111111111')))->isValid())->toBeTrue(); // 19, válido no Luhn
    });

    it('agrees with an independent Luhn on 1,000 random numbers of every allowed length', function () {
        for ($i = 0; $i < 1000; $i++) {
            $length = 8 + ($i % 12);
            $body = '1';
            for ($j = 1; $j < $length - 1; $j++) {
                $body .= random_int(0, 9);
            }
            $value = paymentCardLuhn($body);
            expect((new PaymentCard($value))->isValid())->toBeTrue();
            $wrong = substr($value, 0, -1) . (((int) substr($value, -1) + 1) % 10);
            expect((new PaymentCard($wrong))->validate()->reason)->toBe(ReasonCode::BadCheckDigit);
        }
    });

    it('doubles a digit above 4 and subtracts 9', function () {
        for ($d = 0; $d <= 9; $d++) {
            expect((new PaymentCard(paymentCardLuhn("1000000{$d}")))->isValid())->toBeTrue();
        }
    });

    it('exposes the raw value via raw()', function () {
        expect((new PaymentCard('4111 1111'))->raw())->toBe('4111 1111');
    });

    it('allowList() and denyList() compare without separators', function () {
        $allowed = (new PaymentCard('1234'))->allowList(['12-34'])->validate();
        expect($allowed->valid)->toBeTrue()
            ->and($allowed->meta)->toBeNull()
            ->and((new PaymentCard('4111111111111111'))->denyList(['4111 1111 1111 1111'])->validate()->reason)->toBe(ReasonCode::Denied);
    });

    it('removes non-ASCII characters, digits of other scripts included', function () {
        expect((new PaymentCard("4111\u{00a0}1111\u{00a0}1111\u{00a0}1111"))->validate()->normalized)->toBe('4111111111111111');
        // U+0664 é ARABIC-INDIC DIGIT FOUR: removido, então sobram 15 uns.
        $result = (new PaymentCard("\u{0664}111111111111111"))->validate();
        expect($result->reason)->toBe(ReasonCode::KnownInvalid)
            ->and($result->normalized)->toBe('111111111111111');
    });

    it('answers a 1 MB input in linear time, without backtracking', function () {
        $mb = 1024 * 1024;
        foreach ([str_repeat('1', $mb), str_repeat('a', $mb), str_repeat('1 ', $mb / 2), str_repeat("\xff", $mb)] as $value) {
            $doc = (new PaymentCard($value))->denyList(['0'])->allowList(['1']);
            $result = $doc->validate();
            expect($result->reason)->toBe(ReasonCode::WrongLength)
                ->and($doc->format())->toBe($result->normalized);
        }
    });

    it('offers static shortcuts that mirror the TypeScript helpers', function () {
        expect(PaymentCard::isValidValue('4111 1111 1111 1111'))->toBeTrue()
            ->and(PaymentCard::isValidValue('4111 1111 1111 1112'))->toBeFalse()
            ->and(PaymentCard::validateValue('4111-1111-1111-1111')->meta)->toEqual(new DocumentMeta(brand: 'visa'))
            ->and(PaymentCard::validateValue('0000000000000000')->reason)->toBe(ReasonCode::KnownInvalid)
            ->and(PaymentCard::formatValue('378282246310005'))->toBe('3782 822463 10005')
            ->and(PaymentCard::stripValue('4111 1111-1111 1111'))->toBe('4111111111111111');
    });
});

describe('PaymentCard::format()', function () {
    it('groups of four, 4-6-5 for Amex and 4-6-4 for Diners', function () {
        expect((new PaymentCard('4111111111111111'))->format())->toBe('4111 1111 1111 1111');
        expect((new PaymentCard('4111-1111-1111-1111'))->format())->toBe('4111 1111 1111 1111');
        expect((new PaymentCard('378282246310005'))->format())->toBe('3782 822463 10005');
        expect((new PaymentCard('341111111111111'))->format())->toBe('3411 111111 11111');
        expect((new PaymentCard('30569309025904'))->format())->toBe('3056 930902 5904');
        expect((new PaymentCard('36111111111111'))->format())->toBe('3611 111111 1111');
        expect((new PaymentCard('38111111111111'))->format())->toBe('3811 111111 1111');
        expect((new PaymentCard('35111111111111'))->format())->toBe('3511 1111 1111 11');
        expect((new PaymentCard('3711111111111111'))->format())->toBe('3711 1111 1111 1111');
        expect((new PaymentCard('3411111111111111'))->format())->toBe('3411 1111 1111 1111');
        expect((new PaymentCard('9341111111111111'))->format())->toBe('9341 1111 1111 1111');
        expect((new PaymentCard('411111111111111'))->format())->toBe('4111 1111 1111 111');
        expect((new PaymentCard('4222222222222'))->format())->toBe('4222 2222 2222 2');
        expect((new PaymentCard('123456789012'))->format())->toBe('1234 5678 9012');
        expect((new PaymentCard('1234567890123456789'))->format())->toBe('1234 5678 9012 3456 789');
        expect((new PaymentCard('12345678901'))->format())->toBe('12345678901');
        expect((new PaymentCard('12345678901234567890'))->format())->toBe('12345678901234567890');
        expect((new PaymentCard('3711111111111'))->format())->toBe('3711 1111 1111 1');
        expect((new PaymentCard('34111111111111'))->format())->toBe('3411 1111 1111 11');
        expect((new PaymentCard('301111111111111'))->format())->toBe('3011 1111 1111 111');
        expect((new PaymentCard('3011111111111'))->format())->toBe('3011 1111 1111 1');
        expect((new PaymentCard('31111111111111'))->format())->toBe('3111 1111 1111 11');
        expect((new PaymentCard('33111111111111'))->format())->toBe('3311 1111 1111 11');
        expect((new PaymentCard('39111111111111'))->format())->toBe('3911 1111 1111 11');
        expect((new PaymentCard('331111111111111'))->format())->toBe('3311 1111 1111 111');
        expect((new PaymentCard('381111111111111'))->format())->toBe('3811 1111 1111 111');
        expect((new PaymentCard('4111 1111 1111 1111'))->strip())->toBe('4111111111111111');
    });
});
