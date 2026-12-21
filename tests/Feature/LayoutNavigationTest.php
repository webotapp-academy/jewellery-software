<?php

namespace Tests\Feature;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Core\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LayoutNavigationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function pages(): array
    {
        return [
            'dashboard' => ['dashboard', 'Dashboard & Analytics'],
            'pos' => ['pos.index', 'Jewellery POS'],
            'invoices' => ['pos.invoices', 'Invoices & Returns'],
            'inventory' => ['inventory.index', 'Inventory & Stock'],
            'labels' => ['inventory.labels', 'Barcode & Tags'],
            'rates' => ['rates.index', 'Metal Rates'],
            'settings' => ['settings.index', 'Showroom Settings'],
        ];
    }

    #[DataProvider('pages')]
    public function test_only_the_current_page_is_marked_in_navigation(string $routeName, string $label): void
    {
        $xpath = $this->xpath($this->get(route($routeName))->assertOk()->getContent());

        $current = $xpath->query('//nav//a[@aria-current="page"]');
        $this->assertSame(1, $current->length);
        $this->assertSame($label, trim($current->item(0)->textContent));
    }

    public function test_invoice_detail_marks_invoices_as_current(): void
    {
        $xpath = $this->xpath($this->get(route('pos.invoice', Invoice::firstOrFail()))->assertOk()->getContent());

        $this->assertSame('Invoices & Returns', trim($xpath->query('//nav//a[@aria-current="page"]')->item(0)->textContent));
    }

    public function test_shell_has_skip_link_drawer_toggle_and_page_title(): void
    {
        $html = $this->get(route('inventory.index'))->assertOk()->getContent();
        $xpath = $this->xpath($html);

        $skip = $xpath->query('//a[@href="#main"]')->item(0);
        $this->assertNotNull($skip);
        $this->assertNotNull($xpath->query('//main[@id="main"]')->item(0));

        $toggle = $xpath->query('//button[@aria-controls="app-nav"]')->item(0);
        $this->assertNotNull($toggle);
        $this->assertSame('false', $toggle->getAttribute('aria-expanded'));
        $this->assertNotNull($xpath->query('//aside[@id="app-nav"]//button[@aria-label="Close navigation"]')->item(0));

        $this->assertStringStartsWith('Unique Item Inventory', trim($xpath->query('//title')->item(0)->textContent));
    }

    public function test_every_table_scrolls_inside_its_card(): void
    {
        foreach (['dashboard', 'inventory.index', 'pos.invoices', 'purchases.index', 'finance.index', 'admin.reports'] as $routeName) {
            $xpath = $this->xpath($this->get(route($routeName))->assertOk()->getContent());

            foreach ($xpath->query('//table') as $table) {
                $this->assertStringContainsString('table-scroll', $table->parentNode->getAttribute('class'), $routeName);
            }
        }
    }

    public function test_business_identity_is_read_once_per_page(): void
    {
        $settingsQueries = 0;
        DB::listen(function (QueryExecuted $query) use (&$settingsQueries): void {
            if (str_contains($query->sql, '"settings"') && in_array('business_name', $query->bindings, true)) {
                $settingsQueries++;
            }
        });

        $this->get(route('inventory.index'))->assertOk()->assertSee('JewelERP');

        $this->assertSame(1, $settingsQueries);
    }

    private function xpath(string $html): DOMXPath
    {
        $document = new DOMDocument;
        libxml_use_internal_errors(true);
        $document->loadHTML($html);
        libxml_clear_errors();

        return new DOMXPath($document);
    }
}
