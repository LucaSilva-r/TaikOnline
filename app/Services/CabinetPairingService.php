<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

class CabinetPairingService
{
    public const CODE_LIFETIME_SECONDS = 30;

    public const SESSION_LIFETIME_SECONDS = 10;

    /** How long a Waddamburo cabinet waits for the card a player is adding to their account (claimLink). */
    public const LINK_LIFETIME_SECONDS = 60;

    /** A cabinet takes one card link this often at most: the link panel covers its attract screen. */
    public const LINK_COOLDOWN_SECONDS = 120;

    private const MAX_ALLOCATION_ATTEMPTS = 20;

    public function __construct(private CabinetPairingCodeGenerator $codeGenerator) {}

    /**
     * @param  int|null  $wdbCabinetId  a Waddamburo cabinet's WdbCabinet id: only those take card links
     * @return array{
     *     status: string,
     *     session: string|null,
     *     code: string|null,
     *     expires_in: int|null,
     *     command_id: string|null,
     *     access_code: string|null,
     *     name: string|null
     * }
     */
    public function poll(
        string $cabinetId,
        string $state,
        bool $accepting,
        ?string $sessionToken,
        ?string $ackCommandId,
        ?int $wdbCabinetId = null,
    ): array {
        // 'unknown' is a cabinet that cannot classify its own scene: pre-Murasaki
        // builds load every asset through std::ifstream, so the plugin's cellFsOpen
        // hook never sees a path to classify. Those cabinets still gate locally on
        // the card reader's own "waiting for a card" signal before polling with
        // accepting=1, which is the same thing this check is approximating.
        if (! $accepting || ! in_array($state, ['attract', 'entry', 'shop', 'unknown'], true)) {
            $this->close($sessionToken);

            return $this->result('closed');
        }

        if ($sessionToken === null) {
            return $this->createSession($cabinetId, $state, $wdbCabinetId);
        }

        $result = Cache::lock($this->sessionLockKey($sessionToken), 2)->get(function () use (
            $sessionToken,
            $cabinetId,
            $state,
            $ackCommandId,
            $wdbCabinetId,
        ): array {
            $session = Cache::get($this->sessionKey($sessionToken));

            if (! is_array($session) || ($session['cabinet_id'] ?? null) !== $cabinetId) {
                return $this->createSession($cabinetId, $state, $wdbCabinetId);
            }

            $command = is_array($session['command'] ?? null) ? $session['command'] : null;
            if ($command !== null && $ackCommandId !== null && hash_equals($command['id'], $ackCommandId)) {
                $session['command'] = null;
                $session['completed'] = true;
                $command = null;
            }

            $session['state'] = $state;
            // The operator's switch, live: a cabinet that stops allowing links takes none.
            $session['wdb'] = $wdbCabinetId;

            if ($command !== null) {
                Cache::put($this->sessionKey($sessionToken), $session, self::SESSION_LIFETIME_SECONDS);

                return $this->result(
                    status: 'claimed',
                    sessionToken: $sessionToken,
                    commandId: $command['id'],
                    accessCode: $command['access_code'],
                );
            }

            if (($session['completed'] ?? false) === true) {
                Cache::put($this->sessionKey($sessionToken), $session, self::SESSION_LIFETIME_SECONDS);

                return $this->result('complete', $sessionToken);
            }

            $now = now()->timestamp;
            // A player adding a card: the cabinet shows their name until a card is read (takeLink) or time runs out.
            $link = is_array($session['link'] ?? null) ? $session['link'] : null;
            // Somebody started a game (the entry's timer runs) or links are off: the link is dropped.
            if ($link !== null && ($state !== 'attract' || $wdbCabinetId === null)) {
                $link['expires_at'] = 0;
                if (is_int($session['link_cabinet'] ?? null)) {
                    Cache::forget($this->linkKey($session['link_cabinet']));
                }
            }
            if ($link !== null && $link['expires_at'] > $now) {
                Cache::put($this->sessionKey($sessionToken), $session, self::SESSION_LIFETIME_SECONDS);

                return $this->result('linking', $sessionToken, name: $link['name']);
            }
            if ($link !== null) {
                $session['link'] = null;
                $session['code_expires_at'] = 0;
            }

            $expiresAt = (int) ($session['code_expires_at'] ?? 0);
            if ($expiresAt <= $now) {
                $this->forgetCode($session['code'] ?? null);
                [$session['code'], $session['code_expires_at']] = $this->reserveCode($sessionToken);
                $expiresAt = $session['code_expires_at'];
            }

            Cache::put($this->sessionKey($sessionToken), $session, self::SESSION_LIFETIME_SECONDS);

            return $this->result(
                status: 'active',
                sessionToken: $sessionToken,
                code: $session['code'],
                expiresIn: max(1, $expiresAt - $now),
            );
        });

        return is_array($result) ? $result : $this->result('busy', $sessionToken);
    }

    public function claim(string $code, string $accessCode): bool
    {
        if (preg_match('/\A[0-9]{6}\z/', $code) !== 1 || preg_match('/\A[0-9]{20}\z/', $accessCode) !== 1) {
            return false;
        }

        $claimed = Cache::lock($this->codeLockKey($code), 2)->get(function () use ($code, $accessCode): bool {
            $sessionToken = Cache::get($this->codeKey($code));
            if (! is_string($sessionToken)) {
                return false;
            }

            $result = Cache::lock($this->sessionLockKey($sessionToken), 2)->get(function () use (
                $sessionToken,
                $code,
                $accessCode,
            ): bool {
                $session = Cache::get($this->sessionKey($sessionToken));
                if (! is_array($session)
                    || ($session['code'] ?? null) !== $code
                    || ($session['completed'] ?? false) === true
                    || is_array($session['command'] ?? null)
                    || (int) ($session['code_expires_at'] ?? 0) <= now()->timestamp) {
                    return false;
                }

                $session['command'] = [
                    'id' => Str::uuid()->toString(),
                    'access_code' => $accessCode,
                ];
                $session['code'] = null;
                $session['code_expires_at'] = null;

                Cache::forget($this->codeKey($code));
                Cache::put($this->sessionKey($sessionToken), $session, self::SESSION_LIFETIME_SECONDS);

                return true;
            });

            return $result === true;
        });

        return $claimed === true;
    }

    /**
     * A logged-in player entered a Waddamburo cabinet's code to link a card: the cabinet shows their name and the
     * next card it reads replaces theirs (WaddamburoController::card, through takeLink). Only on the attract screen of
     * a cabinet whose operator allows it, once per LINK_COOLDOWN_SECONDS a cabinet.
     *
     * @return 'linking'|'invalid'|'no_links'|'in_use'|'busy' invalid: no such code (or it expired); no_links: the
     *                                                        cabinet does not link cards (not Waddamburo's, or its operator turned links off); in_use: not on its attract
     *                                                        screen (a game is being started or played); busy: it linked a card a moment ago
     */
    public function claimLink(string $code, int $userId, string $name): string
    {
        if (preg_match('/\A[0-9]{6}\z/', $code) !== 1) {
            return 'invalid';
        }

        $claimed = Cache::lock($this->codeLockKey($code), 2)->get(function () use ($code, $userId, $name): string {
            $sessionToken = Cache::get($this->codeKey($code));
            if (! is_string($sessionToken)) {
                return 'invalid';
            }

            $result = Cache::lock($this->sessionLockKey($sessionToken), 2)->get(function () use (
                $sessionToken,
                $code,
                $userId,
                $name,
            ): string {
                $session = Cache::get($this->sessionKey($sessionToken));
                if (! is_array($session)
                    || ($session['code'] ?? null) !== $code
                    || (int) ($session['code_expires_at'] ?? 0) <= now()->timestamp) {
                    return 'invalid';
                }
                if (! is_int($session['wdb'] ?? null)) {
                    return 'no_links';
                }
                // A player pairing with the code (command, completed) is a game starting too.
                if (($session['state'] ?? null) !== 'attract'
                    || ($session['completed'] ?? false) === true
                    || is_array($session['command'] ?? null)) {
                    return 'in_use';
                }
                if (! Cache::add($this->cooldownKey($session['wdb']), true, self::LINK_COOLDOWN_SECONDS)) {
                    return 'busy';
                }

                // One line on the cabinet's key=value reply: no control characters.
                $name = mb_substr(trim((string) preg_replace('/[\x00-\x1F\x7F=]/u', '', $name)), 0, 32);
                $session['link'] = ['name' => $name, 'expires_at' => now()->addSeconds(self::LINK_LIFETIME_SECONDS)->timestamp];
                $session['link_cabinet'] = $session['wdb'];
                $session['code'] = null;
                $session['code_expires_at'] = null;

                Cache::forget($this->codeKey($code));
                Cache::put($this->sessionKey($sessionToken), $session, self::SESSION_LIFETIME_SECONDS);
                Cache::put($this->linkKey($session['wdb']), ['user_id' => $userId, 'session' => $sessionToken], self::LINK_LIFETIME_SECONDS);

                return 'linking';
            });

            return is_string($result) ? $result : 'invalid';
        });

        return is_string($claimed) ? $claimed : 'invalid';
    }

    /** The player waiting to add the card a Waddamburo cabinet just read (null: none); the cabinet stops waiting. */
    public function takeLink(int $wdbCabinetId): ?int
    {
        $link = Cache::pull($this->linkKey($wdbCabinetId));
        if (! is_array($link)) {
            return null;
        }

        $taken = Cache::lock($this->sessionLockKey($link['session']), 2)->get(function () use ($link): bool {
            $session = Cache::get($this->sessionKey($link['session']));
            if (! is_array($session) || ($session['state'] ?? null) !== 'attract') {
                return false; // a game started meanwhile: the card is the player's, not a link
            }
            $session['link'] = null;
            $session['completed'] = true;
            Cache::put($this->sessionKey($link['session']), $session, self::SESSION_LIFETIME_SECONDS);

            return true;
        });

        return $taken === true ? (int) $link['user_id'] : null;
    }

    /**
     * @return array{
     *     status: string,
     *     session: string|null,
     *     code: string|null,
     *     expires_in: int|null,
     *     command_id: string|null,
     *     access_code: string|null,
     *     name: string|null
     * }
     */
    private function createSession(string $cabinetId, string $state, ?int $wdbCabinetId = null): array
    {
        for ($attempt = 0; $attempt < self::MAX_ALLOCATION_ATTEMPTS; $attempt++) {
            $sessionToken = Str::random(64);
            [$code, $expiresAt] = $this->reserveCode($sessionToken);
            $session = [
                'cabinet_id' => $cabinetId,
                'state' => $state,
                'code' => $code,
                'code_expires_at' => $expiresAt,
                'command' => null,
                'completed' => false,
                'wdb' => $wdbCabinetId,
                'link' => null,
            ];

            if (Cache::add($this->sessionKey($sessionToken), $session, self::SESSION_LIFETIME_SECONDS)) {
                return $this->result(
                    status: 'active',
                    sessionToken: $sessionToken,
                    code: $code,
                    expiresIn: self::CODE_LIFETIME_SECONDS,
                );
            }

            Cache::forget($this->codeKey($code));
        }

        throw new RuntimeException('Unable to allocate a cabinet pairing session.');
    }

    /**
     * @return array{0: string, 1: int}
     */
    private function reserveCode(string $sessionToken): array
    {
        for ($attempt = 0; $attempt < self::MAX_ALLOCATION_ATTEMPTS; $attempt++) {
            $code = $this->codeGenerator->generate();
            if (preg_match('/\A[0-9]{6}\z/', $code) !== 1) {
                continue;
            }

            if (Cache::add($this->codeKey($code), $sessionToken, self::CODE_LIFETIME_SECONDS)) {
                return [$code, now()->addSeconds(self::CODE_LIFETIME_SECONDS)->timestamp];
            }
        }

        throw new RuntimeException('Unable to allocate a cabinet pairing code.');
    }

    private function close(?string $sessionToken): void
    {
        if ($sessionToken === null) {
            return;
        }

        Cache::lock($this->sessionLockKey($sessionToken), 2)->get(function () use ($sessionToken): void {
            $session = Cache::get($this->sessionKey($sessionToken));
            if (is_array($session)) {
                $this->forgetCode($session['code'] ?? null);
            }

            Cache::forget($this->sessionKey($sessionToken));
        });
    }

    private function forgetCode(mixed $code): void
    {
        if (is_string($code) && preg_match('/\A[0-9]{6}\z/', $code) === 1) {
            Cache::forget($this->codeKey($code));
        }
    }

    /**
     * @return array{
     *     status: string,
     *     session: string|null,
     *     code: string|null,
     *     expires_in: int|null,
     *     command_id: string|null,
     *     access_code: string|null,
     *     name: string|null
     * }
     */
    private function result(
        string $status,
        ?string $sessionToken = null,
        ?string $code = null,
        ?int $expiresIn = null,
        ?string $commandId = null,
        ?string $accessCode = null,
        ?string $name = null,
    ): array {
        return [
            'status' => $status,
            'session' => $sessionToken,
            'code' => $code,
            'expires_in' => $expiresIn,
            'command_id' => $commandId,
            'access_code' => $accessCode,
            'name' => $name,
        ];
    }

    private function sessionKey(string $sessionToken): string
    {
        return 'cabinet-pairing:session:'.$sessionToken;
    }

    private function sessionLockKey(string $sessionToken): string
    {
        return 'cabinet-pairing:session-lock:'.$sessionToken;
    }

    private function codeKey(string $code): string
    {
        return 'cabinet-pairing:code:'.$code;
    }

    private function cooldownKey(int $wdbCabinetId): string
    {
        return 'cabinet-pairing:link-cooldown:'.$wdbCabinetId;
    }

    private function linkKey(int $wdbCabinetId): string
    {
        return 'cabinet-pairing:link:'.$wdbCabinetId;
    }

    private function codeLockKey(string $code): string
    {
        return 'cabinet-pairing:code-lock:'.$code;
    }
}
