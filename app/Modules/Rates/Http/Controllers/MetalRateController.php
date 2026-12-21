<?php

namespace App\Modules\Rates\Http\Controllers;

use App\Modules\Core\Http\Controllers\Controller;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Support\CurrencyFormatter;
use App\Modules\Rates\Actions\ApproveMetalRate;
use App\Modules\Rates\Actions\DeleteMetalRate;
use App\Modules\Rates\Actions\PublishMetalRate;
use App\Modules\Rates\Actions\SyncLiveRates;
use App\Modules\Rates\Http\Requests\StoreMetalRateRequest;
use App\Modules\Rates\Http\Requests\SyncLiveRatesRequest;
use App\Modules\Rates\Models\DiamondRateConfig;
use App\Modules\Rates\Models\MetalRate;
use App\Modules\Rates\Support\LiveMetalRateService;
use App\Modules\Rates\Support\LiveRatesUnavailable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

class MetalRateController extends Controller
{
    public function index(Request $request): View
    {
        $rates = MetalRate::with(['branch', 'creator', 'approver'])->withCount('derivedRates')->latest('effective_at')->paginate(25);
        $branches = Branch::where('is_active', true)->get();
        $diamondConfigs = DiamondRateConfig::all();

        $currentRates = [
            'Gold 24K' => MetalRate::latestRate('Gold', '24K'),
            'Gold 22K' => MetalRate::latestRate('Gold', '22K'),
            'Gold 20K' => MetalRate::latestRate('Gold', '20K'),
            'Gold 18K' => MetalRate::latestRate('Gold', '18K'),
            'Gold 14K' => MetalRate::latestRate('Gold', '14K'),
            'Silver 999' => MetalRate::latestRate('Silver', '999'),
            'Platinum 950' => MetalRate::latestRate('Platinum', '950'),
        ];

        $cities = LiveMetalRateService::CITIES;
        $selectedCity = array_key_exists((string) $request->query('city'), $cities) ? (string) $request->query('city') : 'guwahati';

        return view('rates::index', compact('rates', 'branches', 'diamondConfigs', 'currentRates', 'cities', 'selectedCity'));
    }

    public function store(StoreMetalRateRequest $request, PublishMetalRate $publish): RedirectResponse
    {
        $result = $publish->handle($request->validated(), $request->user());

        return back()->with('success', $result['approved'] ? 'Metal rate published.' : 'Rate change submitted for approval.');
    }

    public function approve(Request $request, MetalRate $metalRate, ApproveMetalRate $approve): RedirectResponse
    {
        $approve->handle($metalRate, $request->user());

        return back()->with('success', 'Rate approved.');
    }

    public function destroy(Request $request, MetalRate $metalRate, DeleteMetalRate $delete): RedirectResponse
    {
        $info = $delete->handle($metalRate, $request->user());

        return back()->with('success', "Rate entry for {$info} deleted.");
    }

    public function syncLiveRates(SyncLiveRatesRequest $request, SyncLiveRates $sync): RedirectResponse
    {
        try {
            $result = $sync->handle(
                $request->validated('city'),
                $request->filled('branch_id') ? (int) $request->validated('branch_id') : null,
                $request->user()->id,
            );
        } catch (LiveRatesUnavailable $exception) {
            return back()->withErrors(['api' => 'Live market sync failed: '.$exception->getMessage()]);
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['api' => 'Live market sync failed unexpectedly, so no rates were published. Try again, or enter the rate by hand.']);
        }

        $response = back();
        $notes = [];

        if ($result['pending'] !== []) {
            $notes[] = 'Held for approval because they moved more than 10% from the approved rate: '.$this->rateList($result['pending']).'. You ran this sync, so another manager or admin has to approve them. If the move is real and nobody else can approve, reject them and enter the rate by hand.';
        }

        if ($result['silver_999'] === null) {
            $notes[] = 'Silver was not updated: no feed gave a usable silver price.';
        }

        if ($result['published'] !== []) {
            $response->with('success', "Live market rates published for {$result['city']}: ".$this->rateList($result['published']).'.');
        }

        if ($notes !== []) {
            $response->with('info', implode(' ', $notes));
        }

        return $response;
    }

    /**
     * @param  array<string, float>  $rates  label => rate per gram
     */
    private function rateList(array $rates): string
    {
        return collect($rates)
            ->map(fn (float $rate, string $label): string => "{$label} @ ".CurrencyFormatter::inr($rate, 2).'/g')
            ->implode(', ');
    }
}
