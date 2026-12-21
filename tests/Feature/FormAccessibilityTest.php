<?php

namespace Tests\Feature;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Core\Models\User;
use App\Modules\Crm\Models\Customer;
use App\Modules\Rates\Models\MetalRate;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FormAccessibilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
    }

    /**
     * @return array<int, string>
     */
    private function pages(): array
    {
        return [
            route('dashboard'), route('rates.index'), route('products.index'), route('inventory.index'),
            route('inventory.labels'), route('stones.hallmark'), route('pos.index'), route('pos.invoices'),
            route('pos.invoice', Invoice::firstOrFail()), route('crm.index'), route('crm.show', Customer::firstOrFail()),
            route('old_gold.index'), route('purchases.index'), route('workshop.index'), route('schemes.index'),
            route('finance.index'), route('admin.staff'), route('admin.branches'), route('admin.security'),
            route('admin.reports'), route('settings.index'),
        ];
    }

    public function test_every_form_control_has_a_label_and_ids_are_unique(): void
    {
        $problems = [];

        foreach ($this->pages() as $url) {
            $xpath = $this->parse($this->get($url)->assertOk()->getContent());

            $ids = [];
            foreach ($xpath->query('//*[@id]') as $element) {
                $ids[] = $element->getAttribute('id');
            }
            foreach (array_unique(array_diff_assoc($ids, array_unique($ids))) as $duplicate) {
                $problems[] = "$url: duplicate id \"$duplicate\"";
            }

            $controls = $xpath->query('//input[not(@type="hidden" or @type="submit" or @type="button")] | //select | //textarea');
            foreach ($controls as $control) {
                if (! $this->isLabelled($control, $xpath)) {
                    $problems[] = "$url: unlabelled <{$control->tagName} name=\"{$control->getAttribute('name')}\">";
                }
            }
        }

        $this->assertSame([], $problems);
    }

    /**
     * The browser refuses to submit a number field whose value is off its step, so a
     * prefilled rate with paise (derived purities always have them) must fit the step.
     */
    public function test_prefilled_number_fields_fit_their_step(): void
    {
        $admin = User::where('email', 'admin@jewelerp.in')->firstOrFail();
        MetalRate::create([
            'metal_type' => 'Gold', 'purity' => '22K', 'rate_per_gram' => 7333.6, 'effective_at' => now(),
            'status' => 'approved', 'created_by' => $admin->id, 'approved_by' => $admin->id,
        ]);

        $problems = [];
        foreach ($this->pages() as $url) {
            $xpath = $this->parse($this->get($url)->assertOk()->getContent());

            foreach ($xpath->query('//input[@type="number"][@value != ""]') as $input) {
                $step = $input->getAttribute('step') ?: '1';
                $value = (float) $input->getAttribute('value');
                $base = (float) ($input->getAttribute('min') ?: 0);
                if ($step !== 'any' && abs(fmod(round(($value - $base) / (float) $step, 6), 1)) > 0) {
                    $problems[] = "$url: <input name=\"{$input->getAttribute('name')}\" value=\"$value\" step=\"$step\">";
                }
            }
        }

        $this->assertSame([], $problems);
    }

    public function test_login_form_controls_are_labelled(): void
    {
        auth()->logout();
        $xpath = $this->parse($this->get(route('login'))->assertOk()->getContent());

        foreach ($xpath->query('//input[not(@type="hidden")]') as $control) {
            $this->assertTrue($this->isLabelled($control, $xpath), $control->getAttribute('name'));
        }
    }

    private function parse(string $html): DOMXPath
    {
        $document = new DOMDocument;
        libxml_use_internal_errors(true);
        $document->loadHTML($html);
        libxml_clear_errors();

        return new DOMXPath($document);
    }

    /**
     * Labelled by aria-label(ledby), a wrapping <label>, or a <label for> pointing at its id.
     * Alpine-rendered rows bind ids with :id / :for, so the bound expressions are compared.
     */
    private function isLabelled(DOMElement $control, DOMXPath $xpath): bool
    {
        if ($control->getAttribute('aria-label') !== '' || $control->getAttribute('aria-labelledby') !== '') {
            return true;
        }

        if ($xpath->query('ancestor::label', $control)->length > 0) {
            return true;
        }

        foreach (['id' => 'for', ':id' => ':for'] as $idAttribute => $forAttribute) {
            $id = $control->getAttribute($idAttribute);
            // Bound expressions contain single quotes ('gross-' + row.uid) but never double quotes.
            if ($id !== '' && $xpath->query("//label[@*[name()='$forAttribute'] = \"$id\"]")->length > 0) {
                return true;
            }
        }

        return false;
    }
}
