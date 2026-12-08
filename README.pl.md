# Laravel Fakturownia

Klient API [Fakturowni](https://fakturownia.pl) dla Laravela: faktury, PDF, wysyłka e-mail, płatności, klienci,
produkty oraz wysyłka do **KSeF** z pobieraniem XML i UPO.

[English documentation](README.md)

## Instalacja

```bash
composer require beziworld/laravel-fakturownia
```

```dotenv
FAKTUROWNIA_ACCOUNT=mojafirma          # https://mojafirma.fakturownia.pl
FAKTUROWNIA_API_TOKEN=kod-api          # Ustawienia > Ustawienia konta > Integracja
FAKTUROWNIA_SEND_TO_KSEF=false
```

## Faktura do zamówienia

```php
use Beziworld\Fakturownia\Data\InvoiceRequest;
use Beziworld\Fakturownia\Data\Position;
use Beziworld\Fakturownia\Facades\Fakturownia;

$faktura = Fakturownia::createInvoice(new InvoiceRequest(
    positions: [new Position('Usługa wdrożeniowa', 1, '23', netPrice: 1000.00)],
    buyerName: 'ACME Sp. z o.o.',
    buyerTaxNo: '5261040828',
    buyerEmail: 'faktury@acme.pl',
    paymentTo: now()->addDays(14),
    attributes: ['oid' => $zamowienie->numer, 'oid_unique' => 'yes'],
), sendToKsef: true);

Fakturownia::sendByEmail($faktura->id);
```

## KSeF

```php
$faktura = Fakturownia::sendToKsef($faktura->id);
$stan = Fakturownia::ksefStatus($faktura->id);   // tylko pola KSeF
$stan->ksefNumber;                     // numer KSeF
$stan->isInKsef();                     // przyjęta, ma numer KSeF
$stan->hasKsefError();                 // szczegóły w $stan->ksefErrors
Fakturownia::ksefUpo($faktura->id);    // UPO
```

Przy włączonym KSeF Fakturownia nie wyśle e-mailem faktury dla firmy, zanim ta nie dostanie numeru KSeF;
`sendByEmail()` rzuca wtedy `ApiException`.

## Korekty i proformy

```php
$korekta = Fakturownia::createCorrection(new CorrectionRequest(
    invoiceId: $faktura->id,
    reason: 'Zwrot 1 szt.',
    positions: [new CorrectionPosition('Produkt A1', 2, 246, 1, 123)],
), sendToKsef: true);

$proforma = Fakturownia::createProforma(new InvoiceRequest(/* ... */));
$faktura = Fakturownia::convertProformaToInvoice($proforma->id, sendToKsef: true);
```

## Webhooki

Fakturownia nie podpisuje webhooków, dlatego trasa jest chroniona sekretnym tokenem dopisanym do adresu webhooka
(Ustawienia > API > Webhooki, np. zdarzenia `invoice:create` i `invoice:update`):

```dotenv
FAKTUROWNIA_WEBHOOKS_ENABLED=true
FAKTUROWNIA_WEBHOOK_SECRET=dlugi-losowy-ciag
# adres w Fakturowni: https://example.com/fakturownia/webhook?token=dlugi-losowy-ciag
```

Każde poprawne wywołanie emituje `Events\WebhookReceived`, a gdy dotyczy faktury, także `Events\InvoiceChanged`
z fakturą pobraną ponownie przez API. Zdarzenie przychodzi też po nadaniu numeru KSeF.

## Pozostałe operacje

```php
Fakturownia::invoices(['period' => 'this_month']);
Fakturownia::invoicesBetween(now()->startOfMonth(), now());
Fakturownia::payments();
Fakturownia::pdf($id);
Fakturownia::markAsPaid($id);
Fakturownia::clients(['tax_no' => '5261040828']);
```

## Testy w aplikacji

`Fakturownia::fake()` podmienia odpowiedzi Fakturowni na przygotowane, więc w testach działa prawdziwy klient
i obiekty danych, bez połączenia z siecią. Asercje widzą tylko zapytania wysłane do Fakturowni.

```php
use Beziworld\Fakturownia\Facades\Fakturownia;

Fakturownia::fake();                                                         // faktury, KSeF, PDF, UPO, płatności
Fakturownia::fake(['/invoices/*.json*' => ['id' => 100, 'gov_status' => 'send_error']]);   // nadpisanie endpointu

Fakturownia::assertInvoiceCreated(fn (array $faktura) => $faktura['buyer_tax_no'] === '5261040828');
Fakturownia::assertSentToKsef();
Fakturownia::assertEmailSent(100);
Fakturownia::assertSentCount(2);
Fakturownia::assertNothingSent();
```

## Niezawodność i diagnostyka

- **Ponawianie:** błędy połączenia, HTTP 429 i 5xx zapytań tylko do odczytu (faktury, listy, PDF, status KSeF,
  XML i UPO) są ponawiane z rosnącym opóźnieniem (`FAKTUROWNIA_RETRY_ATTEMPTS=3`, `FAKTUROWNIA_RETRY_SLEEP=200` ms,
  `1` wyłącza). Wystawianie faktur, korekt i płatności, wysyłka e-maili, wysyłka do KSeF i inne zapisy nigdy nie
  są ponawiane: API nie ma klucza idempotencji, więc ponowienie mogłoby utworzyć duplikat dokumentu.
- **Logi:** `FAKTUROWNIA_LOG_CHANNEL` wskazuje kanał logów, do którego trafia metoda, URL, status i czas każdego
  zapytania. Treść, nagłówki i dane dostępowe nigdy nie są logowane; token API jest przesyłany w nagłówku
  `Authorization`, nigdy w adresie.
- **Sprawdzenie połączenia:** `php artisan fakturownia:ping` weryfikuje dane dostępowe zapytaniem tylko do odczytu.
- **About:** `php artisan about` pokazuje konto, obecność tokenu API, domyślną wysyłkę do KSeF, trasę webhooków
  i kanał logów.

## Autor

Pakiet tworzy i rozwija **Kamil Ćwiertnia**, [beziworld.eu](https://beziworld.eu), [biuro@beziworld.eu](mailto:biuro@beziworld.eu).
Potrzebujesz integracji fakturowania lub KSeF? Zapraszam do kontaktu przez [beziworld.eu](https://beziworld.eu).

## Licencja

MIT. Pakiet nie jest powiązany z Fakturownią.
