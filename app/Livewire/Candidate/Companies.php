<?php

namespace App\Livewire\Candidate;

use App\Models\Company;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Global Companies Directory (Phase J): companies hiring now and not hiring, with country/city/sector/size/name filters. */
#[Layout('layouts.app')]
class Companies extends Component
{
    public const SIZE_BUCKETS = ['1-10' => [1, 10], '11-50' => [11, 50], '51-200' => [51, 200], '201-1000' => [201, 1000], '1000+' => [1001, null]];

    #[Url] public string $q = '';
    #[Url] public string $view = 'hiring';   // hiring = companies with open jobs; all = everything we know; watching = the user's watchlist (Phase N)
    #[Url] public string $country = '';
    #[Url] public string $city = '';
    #[Url] public string $industry = '';
    #[Url] public string $size = '';

    public function render()
    {
        $rows = Company::query()
            ->withCount(['jobs' => fn ($j) => $j->where('status', 'active')])
            ->when($this->view === 'watching', fn ($x) => $x->whereHas('watches', fn ($w) => $w->where('user_id', \Illuminate\Support\Facades\Auth::id())))
            ->when($this->view === 'hiring', fn ($x) => $x->has('jobs', '>', 0)->whereHas('jobs', fn ($j) => $j->where('status', 'active')))
            ->when($this->q !== '', fn ($x) => $x->where('name', 'like', '%'.str_replace(['%', '_'], '', $this->q).'%'))
            ->when($this->country !== '', fn ($x) => $x->where('country', $this->country))
            ->when($this->city !== '', fn ($x) => $x->where('city', 'like', '%'.str_replace(['%', '_'], '', $this->city).'%'))
            ->when($this->industry !== '', fn ($x) => $x->where('industry', 'like', '%'.str_replace(['%', '_'], '', $this->industry).'%'))
            ->when(isset(self::SIZE_BUCKETS[$this->size]), function ($x) {
                [$min, $max] = self::SIZE_BUCKETS[$this->size];
                $x->where('employee_count', '>=', $min)->when($max, fn ($y) => $y->where('employee_count', '<=', $max));
            })
            ->orderByDesc('jobs_count')->orderBy('name')
            ->limit(200)->get();

        return view('livewire.candidate.companies', [
            'rows' => $rows,
            'countries' => Company::query()->whereNotNull('country')->distinct()->orderBy('country')->pluck('country'),
            'sourceCounts' => DB::table('company_source_links')->select('source_key', DB::raw('count(distinct company_id) as n'))->groupBy('source_key')->pluck('n', 'source_key'),
            'companyTotal' => Company::count(),
        ]);
    }
}
