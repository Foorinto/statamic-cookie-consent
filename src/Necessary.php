<?php

namespace Foorintodev\CookieConsent;

use Foorintodev\CookieConsent\Services\Cookie;
use Throwable;

/**
 * Données « Nécessaires » déposées par un autre addon (ou par le code du site), ajoutées à
 * celles du site lui-même : décrites dans la liste des cookies, jamais signalées par la
 * détection, jamais effacées au refus. À réserver à ce qui est vraiment nécessaire au
 * fonctionnement demandé par le visiteur (pas de mesure d'audience ni de publicité).
 *
 *   // bootAddon() / boot() d'un ServiceProvider
 *   if (class_exists(\Foorintodev\CookieConsent\Necessary::class)) {
 *       app(\Foorintodev\CookieConsent\Necessary::class)->add(fn (string $lang) => [
 *           ['name' => 'mon-addon', 'storage' => 'local', 'duration' => '…', 'purpose' => '…'],
 *       ]);
 *   }
 *
 * La fonction reçoit la langue du site et renvoie des tableaux (name, duration, purpose,
 * storage : cookie | local | session, host) ou des objets Services\Cookie. Une liste vide :
 * rien à déclarer pour l'instant. Ajouter une donnée ne redemande pas l'accord aux visiteurs.
 */
final class Necessary
{
    /** @var list<callable(string): iterable> */
    private array $sources = [];

    public function add(callable $source): void
    {
        $this->sources[] = $source;
    }

    /** @return list<Cookie> */
    public function cookies(string $lang): array
    {
        $cookies = [];

        foreach ($this->sources as $source) {
            try {
                foreach ($source($lang) as $item) {
                    if ($cookie = self::cookie($item)) {
                        $cookies[] = $cookie;
                    }
                }
            } catch (Throwable $e) {
                // Un addon en erreur ne doit pas casser le bandeau de toutes les pages.
                report($e);
            }
        }

        return $cookies;
    }

    private static function cookie(mixed $item): ?Cookie
    {
        if ($item instanceof Cookie) {
            return $item;
        }

        if (! is_array($item) || ! is_string($item['name'] ?? null) || trim($item['name']) === '') {
            return null;
        }

        $storage = $item['storage'] ?? 'cookie';

        return new Cookie(
            trim($item['name']),
            (string) ($item['duration'] ?? ''),
            (string) ($item['purpose'] ?? ''),
            in_array($storage, Cookie::STORAGES, true) ? $storage : 'cookie',
            is_string($item['host'] ?? null) && $item['host'] !== '' ? $item['host'] : null,
        );
    }
}
