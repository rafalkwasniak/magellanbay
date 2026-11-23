<?php

namespace App\Http\Controllers\Seller;

use App\Enums\IntegrationType;
use App\Enums\SaleUnit;
use App\Enums\SendingMethod;
use App\Enums\VatRate;
use App\Http\Controllers\Controller;
use App\Http\Requests\Seller\ShopSettingsRequest;
use Illuminate\Contracts\Support\Renderable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Ustawienia sklepu — typowane pola (domyślny VAT), fiszki metod (przelew) oraz
 * WŁĄCZNIKI usług konfigurowanych w Integracjach (Google Analytics). Podział:
 * tutaj włączasz/wyłączasz, konfigurujesz w „Integracje". Edycja przez POST.
 */
class ShopSettingsController extends Controller
{
    public function edit(Request $request): Renderable|RedirectResponse
    {
        $shop = $request->user()->currentShop();

        if ($shop === null) {
            return redirect()->route('seller.dashboard');
        }

        return view('seller.settings.edit', [
            'shop' => $shop,
            'vatRates' => VatRate::cases(),
            'saleUnits' => SaleUnit::cases(),
            'googleAnalyticsId' => $shop->googleAnalyticsId(),
            'googleAnalyticsEnabled' => (bool) $shop->integration(IntegrationType::GoogleAnalytics)?->enabled,
            'fakturowniaConfigured' => $shop->invoicingConfigured(),
            'fakturowniaEnabled' => (bool) $shop->integration(IntegrationType::Invoicing)?->enabled,
            'paynowConfigured' => $shop->onlinePaymentsConfigured(),
            'paynowEnabled' => (bool) $shop->integration(IntegrationType::Payments)?->enabled,
            'paynowAutoInvoice' => $shop->autoInvoiceAfterPayment(),
            'przelewy24Configured' => $shop->przelewy24Configured(),
            'przelewy24Enabled' => (bool) $shop->integration(IntegrationType::Przelewy24)?->enabled,
            'przelewy24AutoInvoice' => $shop->integration(IntegrationType::Przelewy24)?->autoInvoiceAfterPayment() === true,
            'shipxConfigured' => $shop->shipxConfigured(),
            'shipxEnabled' => (bool) $shop->integration(IntegrationType::Shipping)?->enabled,
            'sendingMethods' => SendingMethod::cases(),
        ]);
    }

    public function update(ShopSettingsRequest $request): RedirectResponse
    {
        $shop = $request->user()->currentShop();

        // Pola typowane sklepu (VAT, przelew) — bez włączników integracji ani flagi
        // auto-FV, które żyją na wierszach shop_integrations, nie na kolumnach shops.
        $shop->fill($request->safe()->except([
            'google_analytics_enabled',
            'fakturownia_enabled',
            'paynow_enabled',
            'paynow_auto_invoice',
            'przelewy24_enabled',
            'przelewy24_auto_invoice',
            'shipx_enabled',
        ]));
        $shop->save();

        // Włączniki działają tylko, gdy integracja jest skonfigurowana (istnieje
        // wiersz). Bez konfiguracji checkbox jest wyłączony i nie ma czego przełączać.
        $shop->integration(IntegrationType::GoogleAnalytics)
            ?->update(['enabled' => $request->boolean('google_analytics_enabled')]);

        $shop->integration(IntegrationType::Invoicing)
            ?->update(['enabled' => $request->boolean('fakturownia_enabled')]);

        // Paynow: włącznik + wciśnięta pod nim decyzja auto-FV. Flaga leży w configu
        // integracji, więc merge'ujemy ją, nie ruszając kluczy (api_key/signature_key).
        if ($payments = $shop->integration(IntegrationType::Payments)) {
            $config = $payments->config;
            $config['auto_invoice'] = $request->boolean('paynow_auto_invoice');

            $payments->update([
                'enabled' => $request->boolean('paynow_enabled'),
                'config' => $config,
            ]);
        }

        // Przelewy24: ten sam układ co Paynow — każda bramka niesie własny
        // włącznik i własną decyzję o auto-FV na swoim wierszu integracji.
        if ($przelewy24 = $shop->integration(IntegrationType::Przelewy24)) {
            $config = $przelewy24->config;
            $config['auto_invoice'] = $request->boolean('przelewy24_auto_invoice');

            $przelewy24->update([
                'enabled' => $request->boolean('przelewy24_enabled'),
                'config' => $config,
            ]);
        }

        $shop->integration(IntegrationType::Shipping)
            ?->update(['enabled' => $request->boolean('shipx_enabled')]);

        return redirect()
            ->route('seller.settings.edit')
            ->with('success', 'Zapisano ustawienia sklepu.');
    }
}
