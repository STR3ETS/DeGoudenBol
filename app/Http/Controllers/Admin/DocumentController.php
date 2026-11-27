<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Marketing\Models\PressRelease;
use App\Domain\Marketing\Services\PressReleaseDocument;
use App\Domain\Participants\Enums\EntryStatus;
use App\Domain\Participants\Models\Entry;
use App\Domain\Platform\Services\AuditLogger;
use App\Domain\Ranking\Models\ConfidentialReport;
use App\Domain\Ranking\Notifications\ReportAvailableNotification;
use App\Domain\Testing\Enums\SampleRound;
use App\Filament\Resources\ConfidentialReports\ConfidentialReportResource;
use App\Filament\Resources\Entries\EntryResource;
use App\Filament\Resources\PressReleases\PressReleaseResource;
use App\Filament\Support\EntryScoring;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Portal\PersonalReport;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * De organisatie maakt certificaten, rapporten en persberichten als A4-document vanuit de backoffice
 * (verzoek Raphael 24 nov 2026, naar de aangeleverde sjablonen). Eén of meer tegelijk; de gegevens komen
 * uit het systeem. Wie een onderdeel in de backoffice mag zien, mag er ook het document van maken.
 */
class DocumentController extends Controller
{
    public const int MAX_PER_REQUEST = 200;

    /**
     * Certificaat van deelname voor iedere bevestigde deelnemer in de selectie.
     */
    public function certificates(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->guard(EntryResource::canViewAny())) {
            return $redirect;
        }

        $entries = Entry::query()
            ->whereKey($this->ids($request))
            ->with(['edition', 'company', 'confidentialReport'])
            ->orderBy('public_name')
            ->get()
            ->filter(fn (Entry $entry) => self::hasCertificate($entry))
            ->values();

        abort_if($entries->isEmpty(), 404, 'Geen bevestigde deelnemers in deze selectie.');

        return view('documents.certificate', [
            'entries' => $entries,
            'title' => $entries->count() === 1 ? 'Certificaat '.$entries->first()->public_name : 'Certificaten van deelname',
            'backUrl' => $this->embedded($request) ? null : EntryResource::getUrl('index'),
            'backLabel' => 'Terug naar de inschrijvingen',
            'hint' => match (true) {
                $this->embedded($request) => null,
                $entries->count() === 1 => $entries->first()->public_name,
                default => $entries->count().' certificaten, één per pagina',
            },
        ]);
    }

    /**
     * Rapport per deelnemer. De redactie ziet ook een rapport dat nog niet is vrijgegeven, als concept.
     */
    public function reports(Request $request, AuditLogger $audit): View|RedirectResponse
    {
        if ($redirect = $this->guard(ConfidentialReportResource::canViewAny())) {
            return $redirect;
        }

        $reports = ConfidentialReport::query()
            ->whereKey($this->ids($request))
            ->with(['entry.company.primaryLocation', 'entry.edition', 'entry.province', 'entry.publicationItems'])
            ->get()
            ->map(fn (ConfidentialReport $report) => PersonalReport::forReport($report))
            ->filter()
            ->sortBy(fn (PersonalReport $report) => $report->entry->public_name.' '.$report->report->round->value)
            ->values();

        abort_if($reports->isEmpty(), 404, 'Geen rapporten in deze selectie.');

        // Rapporten koppelen een deelnemer aan zijn scores: vastleggen wie ze heeft uitgedraaid.
        $audit->record('report.documents_generated', null, ['entry_ids' => $reports->map(fn (PersonalReport $report) => $report->entry->getKey())->all()]);

        return view('documents.report', [
            'reports' => $reports,
            'title' => match (true) {
                $this->embedded($request) => 'Rapport',
                $reports->count() === 1 => 'Rapport '.$reports->first()->entry->public_name,
                default => 'Rapporten',
            },
            'backUrl' => $this->embedded($request) ? null : ConfidentialReportResource::getUrl('index'),
            'backLabel' => 'Terug naar de rapporten',
            'hint' => match (true) {
                $this->embedded($request) => null,
                $reports->count() === 1 => $reports->first()->entry->public_name,
                default => $reports->count().' rapporten, één per pagina, op naam gesorteerd',
            },
        ]);
    }

    /**
     * Het rapport zoals het wordt, zolang de cijfers op het scherm Keuring nog concept zijn. Zonder naam
     * van de bakker in de balk; alleen voor wie daar mag keuren.
     */
    public function conceptReport(Request $request, Entry $entry, AuditLogger $audit): View|RedirectResponse
    {
        if ($redirect = $this->guard(EntryScoring::userMayJudge())) {
            return $redirect;
        }

        $report = PersonalReport::concept($entry, $this->round($request));

        abort_if($report === null, 404, 'Nog niet alle cijfers zijn ingevuld.');

        $audit->record('report.concept_viewed', null, ['entry_ids' => [$entry->getKey()]]);

        return view('documents.report', [
            'reports' => collect([$report]),
            'title' => 'Conceptrapport',
            'backUrl' => null,
            'backLabel' => 'Terug',
            'hint' => null,
        ]);
    }

    /**
     * De mail "Uw keuringsrapport is beschikbaar" zoals de bakker hem krijgt, om vooraf te bekijken op
     * het scherm Keuring (vraag Gill 27 nov 2026). Er wordt niets verstuurd.
     */
    public function reportMail(Request $request, Entry $entry): Response|RedirectResponse
    {
        if ($redirect = $this->guard(EntryScoring::userMayJudge())) {
            return $redirect;
        }

        $owner = $entry->loadMissing('company')->company->owners()->first();

        abort_if($owner === null, 404, 'Deze bakker heeft geen account om naar te mailen.');

        return response((string) (new ReportAvailableNotification($entry, $this->round($request)))->toMail($owner)->render());
    }

    /**
     * Het scherm Keuring vraagt met "?product=naturel" om het rapport of de mail van de extra naturel-test.
     */
    private function round(Request $request): SampleRound
    {
        return $request->query('product') === 'naturel' ? SampleRound::Plain : SampleRound::Provincial;
    }

    /**
     * Persbericht als document, ook onder embargo (dat staat er dan groot op).
     */
    public function pressRelease(int $pressRelease): View|RedirectResponse
    {
        if ($redirect = $this->guard(PressReleaseResource::canViewAny())) {
            return $redirect;
        }

        $release = PressRelease::query()->findOrFail($pressRelease);

        return view('documents.press-release', [
            'document' => PressReleaseDocument::for($release),
            'title' => 'Persbericht '.$release->title,
            'backUrl' => PressReleaseResource::getUrl('edit', ['record' => $release]),
            'backLabel' => 'Terug naar het persbericht',
            'hint' => $release->scopeLabel(),
        ]);
    }

    public static function hasCertificate(Entry $entry): bool
    {
        return $entry->status->occupiesPlace() && $entry->status !== EntryStatus::PendingPayment;
    }

    /**
     * Het document staat in het scherm Keuring: geen teruglink en geen naam van de bakker in de balk
     * erboven, zodat "blind keuren" ook hier klopt.
     */
    private function embedded(Request $request): bool
    {
        return $request->boolean('ingesloten');
    }

    /**
     * Gasten gaan naar de backoffice-login; een medewerker zonder de juiste rol krijgt geen toegang.
     */
    private function guard(bool $allowed): ?RedirectResponse
    {
        $user = auth('web')->user();

        if (! $user instanceof User) {
            return redirect('/admin/login');
        }

        abort_unless($user->is_active && $allowed, 403);

        return null;
    }

    /**
     * @return list<int>
     */
    private function ids(Request $request): array
    {
        $ids = collect(explode(',', (string) $request->query('ids')))
            ->map(fn (string $id) => (int) trim($id))
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->take(self::MAX_PER_REQUEST)
            ->values()
            ->all();

        abort_if($ids === [], 404);

        return $ids;
    }
}
