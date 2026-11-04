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
$faktura->ksefNumber;                  // numer KSeF
Fakturownia::ksefUpo($faktura->id);    // UPO
```

## Pozostałe operacje

```php
Fakturownia::invoices(['period' => 'this_month']);
Fakturownia::pdf($id);
Fakturownia::markAsPaid($id);
Fakturownia::clients(['tax_no' => '5261040828']);
```

## Autor

Pakiet tworzy i rozwija **Kamil Ćwiertnia**, [beziworld.eu](https://beziworld.eu), [biuro@beziworld.eu](mailto:biuro@beziworld.eu).
Potrzebujesz integracji fakturowania lub KSeF? Zapraszam do kontaktu przez [beziworld.eu](https://beziworld.eu).

## Licencja

MIT. Pakiet nie jest powiązany z Fakturownią.
