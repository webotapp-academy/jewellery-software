<?php

namespace Tests\Feature;

use App\Modules\Core\Models\User;
use App\Modules\Crm\Models\Customer;
use App\Modules\Purchases\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

class InlineHandlerTest extends TestCase
{
    use RefreshDatabase;

    private const HOSTILE_NAME = "x');alert(1);('<b>";

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
    }

    /**
     * Blade escaping is undone by the HTML parser inside on* attributes, so user data
     * there becomes executable. Views must use data attributes handled in app.js.
     */
    public function test_views_contain_no_inline_event_handlers(): void
    {
        $offenders = [];

        foreach (Finder::create()->files()->in(app_path('Modules'))->name('*.blade.php') as $file) {
            if (preg_match_all('/\son[a-z]+\s*=\s*["\']/i', $file->getContents(), $matches)) {
                $offenders[] = $file->getRelativePathname().': '.implode(', ', array_map('trim', $matches[0]));
            }
        }

        $this->assertSame([], $offenders);
    }

    /**
     * Cancelling an invoice, sending gold to the refinery and recording payments are as final as a delete.
     */
    public function test_final_money_and_stock_actions_ask_for_confirmation(): void
    {
        $pages = [
            route('pos.invoices') => '#/invoices/\d+/cancel$#',
            route('old_gold.index') => '#/old-gold/\d+/refinery$#',
            route('purchases.index') => '#/supplier-payments$#',
            route('schemes.index') => '#/schemes/installments/\d+/pay$#',
        ];

        foreach ($pages as $url => $actionPattern) {
            $document = new \DOMDocument;
            libxml_use_internal_errors(true);
            $document->loadHTML($this->get($url)->assertOk()->getContent());
            libxml_clear_errors();

            $matching = 0;
            foreach ($document->getElementsByTagName('form') as $form) {
                if (preg_match($actionPattern, $form->getAttribute('action'))) {
                    $matching++;
                    $this->assertNotSame('', $form->getAttribute('data-confirm'), $form->getAttribute('action'));
                }
            }
            $this->assertGreaterThan(0, $matching, "No form matching $actionPattern on $url; seed data changed?");
        }
    }

    public function test_hostile_names_render_as_inert_text_in_delete_confirmations(): void
    {
        Customer::query()->firstOrFail()->update(['name' => self::HOSTILE_NAME]);
        Supplier::query()->firstOrFail()->update(['name' => self::HOSTILE_NAME]);

        foreach ([route('crm.index'), route('purchases.index')] as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            $this->assertStringNotContainsString(self::HOSTILE_NAME, $html, $url);
            $this->assertStringContainsString('data-confirm="Delete', $html, $url);
            $this->assertStringContainsString(e(self::HOSTILE_NAME), $html, $url);
        }
    }
}
