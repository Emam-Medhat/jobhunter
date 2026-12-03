<?php

namespace App\Livewire\Candidate;

use App\Jobs\ProcessCv;
use App\Models\Cv;
use App\Models\CvParsed;
use App\Services\AuditLogger;
use App\Services\Cv\CvData;
use App\Services\Cv\CvParser;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class CvReview extends Component
{
    public int $cvId;
    public array $form = [];
    public string $skillsText = '';
    public string $certsText = '';
    public bool $saved = false;

    public function mount(int $cv): void
    {
        $this->cvId = $cv;
        $this->cv();   // 404 unless it is the signed-in user's CV
        $this->load();
    }

    private function cv(): Cv
    {
        return Cv::where('user_id', Auth::id())->findOrFail($this->cvId);
    }

    private function load(): void
    {
        $p = CvParsed::where('cv_id', $this->cvId)->first();
        $this->form = CvData::normalize($p?->data ?? []);
        $this->skillsText = implode(', ', $this->form['skills']);
        $this->certsText = implode("\n", $this->form['certifications']);
    }

    public function add(string $list): void
    {
        $blank = ['experience' => ['title' => '', 'company' => '', 'start' => '', 'end' => '', 'description' => ''], 'education' => ['degree' => '', 'institution' => '', 'year' => ''],
            'languages' => ['language' => '', 'level' => ''], 'projects' => ['name' => '', 'description' => '']];
        abort_unless(isset($blank[$list]), 422);
        $this->form[$list][] = $blank[$list];
    }

    public function remove(string $list, int $i): void
    {
        abort_unless(in_array($list, ['experience', 'education', 'languages', 'projects'], true), 422);
        unset($this->form[$list][$i]);
        $this->form[$list] = array_values($this->form[$list]);
    }

    public function save(): void
    {
        $this->cv();
        $data = $this->form;
        $data['skills'] = preg_split('/[,\n]+/', $this->skillsText);
        $data['certifications'] = preg_split('/\n+/', $this->certsText);
        CvParsed::updateOrCreate(['cv_id' => $this->cvId], ['data' => CvData::normalize($data), 'parser_version' => CvParser::VERSION, 'user_corrected' => true, 'corrected_at' => now()]);
        AuditLogger::log('cv.corrected', Auth::user(), ['cv_id' => $this->cvId]);
        $this->load();
        $this->saved = true;
    }

    public function analyze(): void
    {
        $cv = $this->cv()->load('parsed');
        \App\Services\Cv\AnalysisService::request($cv);
    }

    public function reparse(): void
    {
        $cv = $this->cv();
        $cv->forceFill(['extraction_status' => 'pending'])->save();
        CvParsed::where('cv_id', $this->cvId)->delete();   // explicit action by the owner: discards earlier corrections
        ProcessCv::dispatch($this->cvId);
        $this->load();
    }

    public function render()
    {
        return view('livewire.candidate.cv-review', ['cv' => $this->cv(), 'analyses' => \App\Models\CvAnalysis::where('cv_id', $this->cvId)->orderByDesc('id')->limit(10)->get()]);
    }
}
