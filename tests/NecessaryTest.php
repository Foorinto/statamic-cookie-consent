<?php

namespace Foorintodev\CookieConsent\Tests;

use Foorintodev\CookieConsent\Necessary;
use Foorintodev\CookieConsent\Services\Cookie;
use Foorintodev\CookieConsent\Settings;
use RuntimeException;
use Statamic\Facades\Antlers;

// Données nécessaires déclarées par un autre addon (ex. la mémoire des pop-ups).
class NecessaryTest extends TestCase
{
    private function declarePopups(): void
    {
        app(Necessary::class)->add(fn (string $lang) => [[
            'name' => 'popups',
            'storage' => 'local',
            'duration' => $lang === 'fr' ? 'Jusqu\'à effacement' : 'Until deleted',
            'purpose' => 'Pop-ups already seen or closed.',
        ]]);
    }

    private function config(): array
    {
        $html = (string) Antlers::parse('{{ cookie_consent }}', [], true);
        preg_match('#<script type="application/json" id="cookie-consent-config">(.*?)</script>#s', $html, $m);

        return json_decode($m[1], true);
    }

    public function test_une_seule_liste_pour_toute_l_application(): void
    {
        $this->assertSame(app(Necessary::class), app(Necessary::class));
    }

    public function test_listee_avec_les_donnees_du_site(): void
    {
        $this->declarePopups();

        $html = (string) Antlers::parse('{{ cookie_consent:table }}', [], true);

        $this->assertStringContainsString('<code>popups</code><span class="cc-table-note">Local storage</span>', $html);
        $this->assertStringContainsString('Pop-ups already seen or closed.', $html);
        $this->assertStringContainsString('Until deleted', $html);
        $this->assertLessThan(strpos($html, '<code>popups</code>'), strpos($html, '<code>XSRF-TOKEN</code>'), 'Après les données du site');
    }

    public function test_la_detection_la_connait_et_l_accord_n_est_pas_redemande(): void
    {
        $before = Settings::forSite()->version();
        $this->declarePopups();

        $site = collect($this->config()['services'])->firstWhere('id', 'site');

        $this->assertContains(['name' => 'popups', 'storage' => 'local'], $site['cookies']);
        $this->assertSame('necessary', $site['category']);
        $this->assertSame($before, (new Settings(null, 'en'))->version());
    }

    public function test_dans_la_langue_du_site(): void
    {
        $this->declarePopups();

        $cookie = collect(Settings::forSite()->services()[0]->cookies)->firstWhere('name', 'popups');
        $this->assertSame('Until deleted', $cookie->duration);

        $cookie = collect((new Settings(null, 'fr'))->services()[0]->cookies)->firstWhere('name', 'popups');
        $this->assertSame('Jusqu\'à effacement', $cookie->duration);
    }

    public function test_objets_cookie_valeurs_inattendues_et_erreurs(): void
    {
        $necessary = app(Necessary::class);
        $necessary->add(fn () => [new Cookie('objet', '1 an', 'Déjà un objet.', 'session')]);
        $necessary->add(fn () => [['name' => ''], 'texte', null, ['name' => 'drole', 'storage' => 'disque', 'host' => '']]);
        $necessary->add(fn () => throw new RuntimeException('addon en panne'));
        $necessary->add(fn () => []);

        $cookies = $necessary->cookies('en');

        $this->assertSame(['objet', 'drole'], array_map(fn (Cookie $c) => $c->name, $cookies));
        $this->assertSame('session', $cookies[0]->storage);
        $this->assertSame('cookie', $cookies[1]->storage, 'Stockage inconnu : cookie');
        $this->assertNull($cookies[1]->host);
    }
}
