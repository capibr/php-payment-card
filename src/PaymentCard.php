<?php

declare(strict_types=1);

namespace Capibr\PaymentCard;

use Capibr\Core\Contracts\AbstractValidatableDocument;
use Capibr\Core\Contracts\DocumentMeta;
use Capibr\Core\Contracts\ReasonCode;
use Capibr\Core\Contracts\ValidationResult;
use Capibr\Core\Support\Random;

/**
 * Valida números de cartão de pagamento (PAN) pelo algoritmo de Luhn (módulo 10, ISO/IEC 7812).
 *
 * A validação é só de integridade: prova que o número é bem formado e passa no dígito
 * verificador, não que o cartão existe, está ativo ou foi emitido. `meta->brand` é uma
 * heurística de BIN de melhor esforço ({@see BRAND_RULES}) que pode envelhecer quando os
 * emissores mudam as faixas; não confie nela para autorização.
 *
 * Use como objeto (`(new PaymentCard($value))->validate()`, com listas de permissão e de bloqueio)
 * ou pelos atalhos estáticos, que espelham os auxiliares do TypeScript:
 *
 * | PHP                                    | TypeScript                   |
 * | -------------------------------------- | ---------------------------- |
 * | `PaymentCard::validateValue($v)`            | `validate(v)`                |
 * | `PaymentCard::isValidValue($v)`             | `isValid(v)`                 |
 * | `PaymentCard::formatValue($v)`              | `format(v)`                  |
 * | `PaymentCard::stripValue($v)`               | `strip(v)`                   |
 * | `PaymentCard::generate($brand, $formatted)` | `generate(brand, formatted)` |
 *
 * @api
 */
final class PaymentCard extends AbstractValidatableDocument
{
    /**
     * Detecção da bandeira pelo BIN, avaliada em ordem. Elo e Hipercard vêm antes de Visa,
     * Mastercard e Amex porque suas faixas começam com 4, 5 ou 6 e ficariam encobertas.
     * Cada regra é [bandeira, lista de regex sobre os dígitos]. Os padrões só veem um número
     * já validado (8 dígitos ou mais), então cada faixa é escrita com o mínimo de dígitos que
     * a distingue: '509' vale por 509000-509999 e '2[3-6]' por 2300-2699.
     *
     * @var list<array{string, list<string>}>
     */
    private const BRAND_RULES = [
        ['elo', [
            '/^(401178|401179|431274|438935|451416|457393|457631|457632|504175)/',
            '/^(627780|636297|636368)/',
            '/^(506699|5067[0-6]\d|50677[0-8])/',
            '/^509/',
            '/^(65003[1-3]|65003[5-9]|6500[45]\d)/',
            '/^(65040[5-9]|6504[1-3]\d|65048[5-9]|65049\d|6505[0-2]\d|65053[0-8])/',
            '/^(65054[1-9]|6505[5-8]\d|65059[0-8]|6507[0-6]\d|65077[0-8]|65081[0-9]|6508[2-8]\d)/',
            '/^(65165[2-9]|6516[6-7]\d|65500\d|6550[1-4]\d|65505[0-8])/',
        ]],
        ['hipercard', [
            '/^(384100|384140|384160|606282|637095|637568|637599|637609|637612)/',
        ]],
        ['amex', ['/^3[47]/']],
        ['visa', ['/^4/']],
        ['mastercard', ['/^(5[1-5]|222[1-9]|22[3-9]\d|2[3-6]|27[01]\d|2720)/']],
    ];

    /**
     * Layout do gerador por bandeira: prefixos de BIN e o tamanho total. Os prefixos são
     * escolhidos para que as regras de BIN acima sempre detectem a bandeira pretendida
     * (nenhum prefixo Visa cai numa faixa Elo e nenhum prefixo é um só dígito repetido).
     *
     * @var array<string, array{list<string>, int}>
     */
    private const GENERATE_BRANDS = [
        'visa' => [['47', '48', '49'], 16],
        'mastercard' => [['51', '52', '53', '54'], 16],
        'amex' => [['34', '37'], 15],
        'elo' => [['636368', '504175', '627780'], 16],
        'hipercard' => [['606282', '637095'], 16],
    ];

    /** Valor dobrado de cada dígito no Luhn: 2 x d, menos 9 quando passa de 9. */
    private const DOUBLED = [0, 2, 4, 6, 8, 1, 3, 5, 7, 9];

    /** Valida $value e devolve o resultado completo; meta->brand traz a bandeira, se conhecida. */
    public static function validateValue(string $value): ValidationResult
    {
        return (new self($value))->validate();
    }

    /** True quando $value tem de 8 a 19 dígitos e passa no Luhn, com ou sem separadores. */
    public static function isValidValue(string $value): bool
    {
        return (new self($value))->isValid();
    }

    /**
     * Agrupa os dígitos como impressos no cartão (4-6-5 no Amex, 4-6-4 no Diners, grupos de
     * quatro nos demais; melhor esforço: um valor com menos de 12 ou mais de 19 dígitos volta limpo).
     */
    public static function formatValue(string $value): string
    {
        return (new self($value))->format();
    }

    /** Remove todo caractere que não é dígito. */
    public static function stripValue(string $value): string
    {
        return (new self($value))->strip();
    }

    /**
     * Gera um número de cartão de teste que passa no Luhn e cujo BIN é detectado como $brand.
     * Só para dados de teste: não é um cartão real.
     *
     * @param 'visa'|'mastercard'|'amex'|'elo'|'hipercard' $brand Visa por padrão.
     * @param bool $formatted Quando true, devolve o número agrupado como impresso no cartão.
     *
     * @throws \InvalidArgumentException Quando $brand não é uma das bandeiras aceitas.
     */
    public static function generate(string $brand = 'visa', bool $formatted = false): string
    {
        if (!array_key_exists($brand, self::GENERATE_BRANDS)) {
            throw new \InvalidArgumentException("Unknown card brand: {$brand}");
        }

        [$prefixes, $length] = self::GENERATE_BRANDS[$brand];
        $body = Random::randomDigits($length - 1, $prefixes[Random::randomInt(0, count($prefixes) - 1)]);
        $value = $body . self::luhnDigit($body);

        return $formatted ? (new self($value))->format() : $value;
    }

    protected function documentName(): string
    {
        return 'payment-card';
    }

    protected function doValidate(): ?ReasonCode
    {
        $digits = $this->sanitize($this->raw());

        // A ISO/IEC 7812 permite de 8 a 19 dígitos.
        $len = strlen($digits);
        if ($len < 8 || $len > 19) {
            return ReasonCode::WrongLength;
        }

        // Um só dígito repetido (só zeros, por exemplo) pode passar no Luhn, mas nunca é um PAN
        // real, em linha com os outros validadores de documentos.
        if (preg_match('/^(\d)\1*$/', $digits) === 1) {
            return ReasonCode::KnownInvalid;
        }

        return self::luhnSum($digits, false) % 10 === 0 ? null : ReasonCode::BadCheckDigit;
    }

    /**
     * Agrupa os dígitos do jeito que são impressos no cartão: 4-6-5 num American Express de
     * 15 dígitos (34, 37), 4-6-4 num Diners Club de 14 dígitos (30, 36, 38) e grupos de
     * quatro em qualquer outro de 12 a 19 dígitos. Valores mais curtos ou mais longos voltam
     * sem alteração.
     */
    protected function mask(string $stripped): string
    {
        if (preg_match('/^(?:3[47]\d{13}|3[068]\d{12})$/', $stripped) === 1) {
            return substr($stripped, 0, 4) . ' ' . substr($stripped, 4, 6) . ' ' . substr($stripped, 10);
        }

        if (preg_match('/^\d{12,19}$/', $stripped) === 1) {
            return implode(' ', str_split($stripped, 4));
        }

        return $stripped;
    }

    /** Bandeira do cartão deduzida do BIN (melhor esforço); null quando nenhuma regra casa. */
    protected function extractMeta(string $normalized): DocumentMeta
    {
        foreach (self::BRAND_RULES as [$brand, $patterns]) {
            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $normalized) === 1) {
                    return new DocumentMeta(brand: $brand);
                }
            }
        }

        return new DocumentMeta();
    }

    /** O dígito verificador que faz $body seguido dele passar no Luhn. */
    private static function luhnDigit(string $body): int
    {
        return (10 - (self::luhnSum($body, true) % 10)) % 10;
    }

    /**
     * Soma ponderada do Luhn a partir do dígito mais à direita, dobrando um dígito sim, outro
     * não (um dígito dobrado acima de 9 perde 9, veja {@see DOUBLED}). $doubleFirst é true
     * quando o dígito verificador ainda não faz parte de $digits, então o dígito mais à
     * direita é o primeiro dobrado.
     */
    private static function luhnSum(string $digits, bool $doubleFirst): int
    {
        $sum = 0;
        $double = $doubleFirst;
        for ($i = strlen($digits) - 1; $i >= 0; $i--) {
            $d = intval($digits[$i]);
            $sum += $double ? self::DOUBLED[$d] : $d;
            $double = !$double;
        }

        return $sum;
    }
}
