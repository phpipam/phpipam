<?php

use AltchaOrg\Altcha\Algorithm\Pbkdf2;
use AltchaOrg\Altcha\Altcha;
use AltchaOrg\Altcha\CreateChallengeOptions;
use AltchaOrg\Altcha\VerifySolutionOptions;

/**
 * Proof-of-work login challenge (ALTCHA)
 *
 * Replaces the image CAPTCHA.  The browser fetches a signed challenge from
 * app/login/altcha-challenge.php, solves the proof of work and posts the result back as the
 * 'altcha' form field; login_check.php verifies it here.
 */
class Altcha_challenge
{
    /** Proof-of-work iterations; roughly a few seconds of browser work, well inside the timeout */
    public const POW_COST = 50000;

    /** Seconds a challenge stays valid, also bounds the one-shot window */
    public const CHALLENGE_LIFETIME = 300;

    /** Maximum number of spent challenge signatures remembered per session */
    public const MAX_PENDING = 20;

    /**
     * Session keys.  'altcha_secret' is derived once per session so a challenge minted for one
     * session cannot be replayed into another; 'altcha_used' holds the signatures already spent.
     */
    private const SESSION_SECRET = 'altcha_secret';

    private const SESSION_USED = 'altcha_used';

    /**
     * Per-session HMAC secret used to sign challenges.
     *
     * @return string
     */
    private function hmac_secret()
    {
        if (! isset($_SESSION[self::SESSION_SECRET]) || ! is_string($_SESSION[self::SESSION_SECRET])) {
            $_SESSION[self::SESSION_SECRET] = bin2hex(random_bytes(32));
        }

        return $_SESSION[self::SESSION_SECRET];
    }

    /**
     * Library instance for this session.
     *
     * @return Altcha
     */
    private function library()
    {
        return new Altcha($this->hmac_secret());
    }

    /**
     * Create a new challenge for the current session.
     *
     * @return array<string, mixed> challenge as the widget expects it, ready to json_encode()
     */
    public function create_challenge()
    {
        $challenge = $this->library()->createChallenge(new CreateChallengeOptions(
            algorithm: new Pbkdf2,
            cost: self::POW_COST,
            expiresAt: time() + self::CHALLENGE_LIFETIME,
        ));

        return $challenge->toArray();
    }

    /**
     * Verify the payload the widget posted.
     *
     * The payload is signed and time-boxed, but nothing in ALTCHA stops a solved payload being
     * posted twice before it expires, so each signature is marked spent as soon as it verifies.
     * That also closes the case where an attacker mints their own challenge: it simply will not
     * carry our session's signature.
     *
     * @param  string|null  $payload  contents of the posted 'altcha' field
     * @return bool
     */
    public function verify($payload)
    {
        if (! is_string($payload) || $payload === '') {
            return false;
        }

        try {
            $result = $this->library()->verifySolution(new VerifySolutionOptions(
                payload: $payload,
                algorithm: new Pbkdf2,
            ));
        } catch (InvalidArgumentException) {
            // not a base64 JSON payload at all
            return false;
        }

        if ($result->verified === false) {
            return false;
        }

        // challenge signature, unique per issued challenge - the right thing to key one-shot on.
        $signature = $this->challenge_signature($payload);
        if ($signature === null) {
            return false;
        }

        $used = $_SESSION[self::SESSION_USED] ?? [];
        $this->prune_used($used);

        // one-shot: a solved payload stays valid until it expires, so refuse to spend it twice
        if (in_array($signature, $used, true)) {
            return false;
        }

        $used[] = $signature;
        $_SESSION[self::SESSION_USED] = $used;

        return true;
    }

    /**
     * Signature of the challenge carried by a posted payload.
     *
     * @param  string  $payload
     * @return string|null
     */
    private function challenge_signature($payload)
    {
        $decoded = base64_decode($payload, true);
        if ($decoded === false) {
            return null;
        }

        $data = json_decode((string) $decoded, true);
        if (! is_array($data) || ! isset($data['challenge']['signature']) || ! is_string($data['challenge']['signature'])) {
            return null;
        }

        return $data['challenge']['signature'];
    }

    /**
     * Bound the list of spent signatures.  Signatures carry no timestamp, so the list is kept to
     * the most recent entries; anything older than one challenge lifetime is rejected by expiry
     * anyway, so forgetting it costs nothing.
     *
     * @param  array<int, mixed>  $used
     * @return void
     */
    private function prune_used(array &$used)
    {
        $used = array_slice(
            array_values(array_filter($used, static fn ($signature): bool => is_string($signature) && strlen($signature) === 64)),
            -self::MAX_PENDING
        );
    }
}
