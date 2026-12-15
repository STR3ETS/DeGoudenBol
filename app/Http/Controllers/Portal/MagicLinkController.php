<?php

namespace App\Http\Controllers\Portal;

use App\Domain\Participants\Services\MagicLinkService;
use App\Domain\Participants\Services\PortalViewing;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Inloggen met een link uit de mail. De link opent eerst een pagina met een knop; pas die klik gebruikt de
 * link (dec 2026). Mailprogramma's zoals Outlook openen links vooraf om ze te controleren; zonder deze stap
 * was de eenmalige link dan al op voordat de bakker zelf klikte, en kwam hij steeds op het inlogscherm.
 */
class MagicLinkController extends Controller
{
    public function show(Request $request, MagicLinkService $magicLinks): View|RedirectResponse
    {
        $token = (string) $request->query('token', '');

        if (! $magicLinks->isValid($token)) {
            return $this->expired();
        }

        return view('portal.auth.inloglink', ['token' => $token]);
    }

    public function login(Request $request, MagicLinkService $magicLinks): RedirectResponse
    {
        $result = $magicLinks->consume((string) $request->input('token', ''));

        if ($result === null) {
            return $this->expired();
        }

        Auth::guard('participant')->login($result['user'], remember: true);
        $request->session()->regenerate();
        $request->session()->forget(PortalViewing::SESSION_KEY);
        $result['user']->forceFill(['last_login_at' => now()])->save();

        return redirect()->to($result['redirect'] ?? route('portaal.dashboard'));
    }

    private function expired(): RedirectResponse
    {
        return redirect()
            ->route('portaal.inloggen')
            ->with('status', 'Deze inloglink is verlopen of al gebruikt. Vraag een nieuwe aan.');
    }
}
