<p align="center">
  <a href="https://capibr.github.io/bibliotecas/payment-card"><img src="https://raw.githubusercontent.com/capibr/.github/main/assets/brand/logo.svg" width="96" alt="Capi, a capivara da Capibr"></a>
</p>

<h1 align="center">capibr/payment-card</h1>

<p align="center">
  <strong>Validação, formatação e geração de número de cartão de pagamento para PHP.</strong><br>
  Offline, sem dependências de terceiros e com a mesma API em TypeScript, Python e Java.
</p>

<p align="center">
  <a href="https://packagist.org/packages/capibr/payment-card"><img src="https://img.shields.io/packagist/v/capibr/payment-card?style=flat-square&color=1F9D55&label=packagist" alt="Versão no Packagist"></a>
  <a href="https://github.com/capibr/br/actions/workflows/ci.yml"><img src="https://img.shields.io/github/actions/workflow/status/capibr/br/ci.yml?branch=main&style=flat-square&label=CI" alt="CI"></a>
  <a href="https://github.com/capibr/br/actions/workflows/ci.yml"><img src="https://img.shields.io/badge/cobertura-100%25-1F9D55?style=flat-square" alt="Cobertura 100%"></a>
  <a href="https://www.php.net"><img src="https://img.shields.io/packagist/dependency-v/capibr/payment-card/php?style=flat-square&color=15402A&label=php" alt="PHP"></a>
  <a href="https://github.com/capibr/br/blob/main/packages/php/payment-card/LICENSE"><img src="https://img.shields.io/badge/licen%C3%A7a-MIT-0E2A1B?style=flat-square" alt="Licença MIT"></a>
</p>

<p align="center">
  <a href="https://capibr.github.io/bibliotecas/payment-card"><b>Documentação</b></a> ·
  <a href="https://capibr.github.io/ferramentas/#payment-card">Testar no navegador</a> ·
  <a href="https://github.com/capibr/br/tree/main/packages/js/payment-card">TypeScript</a> ·
  <a href="https://github.com/capibr/br/tree/main/packages/python/payment-card">Python</a> ·
  <a href="https://github.com/capibr/br/tree/main/packages/java/payment-card">Java</a>
</p>

<br>

Confere o tamanho (8 a 19 dígitos, como na ISO/IEC 7812) e o dígito verificador pelo algoritmo de
Luhn, e tenta identificar a bandeira pelo BIN (Visa, Mastercard, American Express, Elo e Hipercard).
Não diz se o cartão existe, está ativo ou tem limite.

## Instalação

```sh
composer require capibr/payment-card
```

PHP 8.3 ou mais recente. Sem dependências além de
[`capibr/core`](https://github.com/capibr/br/tree/main/packages/php/core).

## Uso

Atalhos estáticos, os mesmos helpers do pacote TypeScript com o sufixo `Value`:

```php
use Capibr\PaymentCard\PaymentCard;

PaymentCard::isValidValue('4111 1111 1111 1111'); // true
PaymentCard::isValidValue('4111 1111 1111 1112'); // false
PaymentCard::formatValue('4111111111111111');     // '4111 1111 1111 1111'
PaymentCard::formatValue('378282246310005');      // '3782 822463 10005' (Amex)
PaymentCard::stripValue('4111-1111-1111-1111');   // '4111111111111111'
PaymentCard::generate();                          // um número Visa de teste, sem espaços
PaymentCard::generate('elo');                     // um número Elo de teste
PaymentCard::generate('amex', true);              // um número Amex de teste, agrupado

$result = PaymentCard::validateValue('4111111111111112');
$result->valid;          // false
$result->reason?->value; // 'bad_check_digit'

PaymentCard::validateValue('6362970000457013')->meta?->brand; // 'elo'
```

Com o objeto você tem listas de permissão e de bloqueio e a versão que lança exceção:

```php
use Capibr\PaymentCard\PaymentCard;
use Capibr\Core\Exceptions\ValidationException;

(new PaymentCard('4111111111111111'))->denyList(['4111 1111 1111 1111'])->validate()->reason; // ReasonCode::Denied

try {
    (new PaymentCard('0000 0000 0000 0000'))->validateOrFail();
} catch (ValidationException $e) {
    $e->reason; // ReasonCode::KnownInvalid
}
```

As listas comparam só os dígitos. A lista de permissão vence tudo, inclusive o dígito
verificador, e um valor aceito por ela não traz `meta`.

## API

| PHP                                                  | TypeScript                   | O que faz                                                                            |
| ---------------------------------------------------- | ---------------------------- | ------------------------------------------------------------------------------------ |
| `PaymentCard::isValidValue($v)`                      | `isValid(v)`                 | `true` quando tem de 8 a 19 dígitos e passa no Luhn, com ou sem separadores          |
| `PaymentCard::validateValue($v)`                     | `validate(v)`                | `ValidationResult` com `valid`, `reason`, `normalized` e `meta`                      |
| `PaymentCard::formatValue($v)`                       | `format(v)`                  | Agrupa os dígitos como no cartão; o que não tem de 12 a 19 dígitos volta sem espaços |
| `PaymentCard::stripValue($v)`                        | `strip(v)`                   | Tira tudo o que não é dígito                                                         |
| `PaymentCard::generate($brand = 'visa', $f = false)` | `generate(brand, formatted)` | Um número de teste da bandeira pedida                                                |
| `new PaymentCard($v)`                                | `new PaymentCard(v)`         | Mesmo comportamento, com `allowList()`, `denyList()`, `validateOrFail()` e `raw()`   |

## Bandeira

`meta->brand` vem do começo do número (o BIN), testado nesta ordem: Elo e Hipercard antes,
porque alguns dos seus BINs começam com 4, 5 ou 6 e seriam lidos como Visa ou Mastercard.

| `meta->brand` | BINs                                                                                                        |
| ------------- | ----------------------------------------------------------------------------------------------------------- |
| `elo`         | BINs e faixas da Elo, como `401178`, `504175`, `506699` a `506778`, `509xxx`, `636368`, `6500xx` a `6550xx` |
| `hipercard`   | `384100`, `384140`, `384160`, `606282`, `637095`, `637568`, `637599`, `637609`, `637612`                    |
| `amex`        | Começa com `34` ou `37`                                                                                     |
| `visa`        | Começa com `4`                                                                                              |
| `mastercard`  | De `51` a `55` e de `2221` a `2720`                                                                         |
| `null`        | Nenhuma das anteriores (Diners, Discover, JCB e outras)                                                     |

A bandeira é uma estimativa: as faixas mudam quando os emissores mudam, então não use
`meta->brand` para autorizar um pagamento.

`meta->brand` sai só do prefixo (o BIN): o tamanho do número não é conferido contra a bandeira. Um
número de 8 a 19 dígitos que passa no Luhn é válido seja qual for a bandeira, então
`3400000000000000` (16 dígitos) vem como `amex`, embora os cartões American Express tenham 15, e
`4111111111119` (13 dígitos) vem como `visa`.

## Formato

`formatValue()` agrupa os dígitos como no cartão impresso: `4-6-5` para American Express (15
dígitos, `34` ou `37`), `4-6-4` para Diners Club (14 dígitos, `30`, `36` ou `38`) e grupos de
quatro para os demais de 12 a 19 dígitos. Com menos de 12 ou mais de 19 dígitos, devolve só os
dígitos.

### Motivos de rejeição

Os valores de `Capibr\Core\Contracts\ReasonCode`, na ordem em que são verificados (as listas vêm
antes do cálculo):

| `reason`          | Quando                                                           |
| ----------------- | ---------------------------------------------------------------- |
| `denied`          | O valor está na lista de bloqueio                                |
| `wrong_length`    | Sobram menos de 8 ou mais de 19 dígitos depois de tirar o resto  |
| `known_invalid`   | Todos os dígitos são iguais (`0000 0000 0000 0000`, por exemplo) |
| `bad_check_digit` | O número não passa no algoritmo de Luhn                          |

`PaymentCard::generate($brand = 'visa', $formatted = false)` gera números de teste da bandeira
pedida (`visa`, `mastercard`, `amex`, `elo` ou `hipercard`), que passam no Luhn e são reconhecidos
como dessa bandeira, mas não são cartões reais. Uma bandeira desconhecida lança
`InvalidArgumentException`.

## Licença

[MIT](https://github.com/capibr/br/blob/main/packages/php/payment-card/LICENSE) · Parte da
[Capibr](https://github.com/capibr), ferramentas abertas para o que só existe no Brasil.
