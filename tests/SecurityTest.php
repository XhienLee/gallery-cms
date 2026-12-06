<?php

declare(strict_types=1);

namespace Gallery\Tests;

use Gallery\ActivityLog;
use Gallery\Database;
use Gallery\Security\Auth;
use Gallery\Security\Csrf;
use Gallery\Security\Throttle;
use Gallery\Settings;
use PDO;
use PHPUnit\Framework\TestCase;

final class SecurityTest extends TestCase
{
    private PDO $db;
    private int $now = 1_800_000_000;

    protected function setUp(): void
    {
        $this->db = Database::connect(':memory:');
        Database::migrate($this->db);
        Database::seed($this->db);
    }

    private function auth(array &$session): Auth
    {
        $throttle = new Throttle($this->db, fn (): int => $this->now);
        return new Auth($this->db, $throttle, new ActivityLog($this->db), $session, 5, 900);
    }

    public function testPasswordsAreHashedWithArgon2id(): void
    {
        $session = [];
        $this->auth($session)->createUser('owner@example.com', 'a long enough password');
        $hash = (string) $this->db->query('SELECT password_hash FROM users')->fetchColumn();
        $this->assertStringStartsWith('$argon2id$', $hash);
    }

    public function testSignInStartsATrackedDeviceSession(): void
    {
        $session = [];
        $auth = $this->auth($session);
        $auth->createUser('owner@example.com', 'a long enough password');

        $result = $auth->attempt('Owner@Example.com ', 'a long enough password', '203.0.113.9', 'Mozilla/5.0 (iPhone) Safari/604.1');
        $this->assertTrue($result['ok']);
        $this->assertIsString($session['device']);

        $user = $auth->user();
        $this->assertNotNull($user);
        $devices = $auth->devices($user['id'], $user['device']);
        $this->assertCount(1, $devices);
        $this->assertSame('Safari on iPhone', $devices[0]['label']);
        $this->assertTrue($devices[0]['phone']);
    }

    public function testFiveFailuresLockSignInEvenWithTheRightPassword(): void
    {
        $session = [];
        $auth = $this->auth($session);
        $auth->createUser('owner@example.com', 'a long enough password');

        for ($i = 1; $i <= 4; $i++) {
            $result = $auth->attempt('owner@example.com', 'wrong', '203.0.113.9', '');
            $this->assertFalse($result['locked']);
            $this->assertSame(5 - $i, $result['remaining']);
        }
        $this->assertTrue($auth->attempt('owner@example.com', 'wrong', '203.0.113.9', '')['locked']);

        $blocked = $auth->attempt('owner@example.com', 'a long enough password', '203.0.113.9', '');
        $this->assertFalse($blocked['ok']);
        $this->assertTrue($blocked['locked']);
        $this->assertGreaterThan(0, $blocked['retry_after']);

        $this->now += 901;
        $this->assertTrue($auth->attempt('owner@example.com', 'a long enough password', '203.0.113.9', '')['ok']);
    }

    public function testUnknownEmailsCountTowardsTheLimitToo(): void
    {
        $session = [];
        $auth = $this->auth($session);
        for ($i = 0; $i < 5; $i++) {
            $auth->attempt('nobody@example.com', 'guess', '198.51.100.1', '');
        }
        $this->assertTrue($auth->attempt('nobody@example.com', 'guess', '198.51.100.1', '')['locked']);
    }

    public function testFailedAndLockedSignInsAreLogged(): void
    {
        $session = [];
        $auth = $this->auth($session);
        for ($i = 0; $i < 5; $i++) {
            $auth->attempt('owner@example.com', 'wrong', '198.51.100.1', '');
        }
        $events = array_column((new ActivityLog($this->db))->recent('signin'), 'event');
        $this->assertContains('Locked', $events);
        $this->assertSame(5, count(array_keys($events, 'Failed sign-in', true)));
    }

    public function testRevokedDevicesAreSignedOutOnTheirNextRequest(): void
    {
        $owner = [];
        $phone = [];
        $this->auth($owner)->createUser('owner@example.com', 'a long enough password');
        $this->auth($owner)->attempt('owner@example.com', 'a long enough password', '203.0.113.9', 'Chrome/120 Windows');
        $this->auth($phone)->attempt('owner@example.com', 'a long enough password', '198.51.100.4', 'iPhone Safari/604.1');

        $me = $this->auth($owner)->user();
        $this->assertNotNull($me);
        $this->assertSame(1, $this->auth($owner)->revokeOthers($me['id'], $me['device']));

        $this->assertNull($this->auth($phone)->user());
        $this->assertNotNull($this->auth($owner)->user());
    }

    public function testChangingThePasswordChecksTheOldOneAndSignsOutOtherDevices(): void
    {
        $owner = [];
        $other = [];
        $this->auth($owner)->createUser('owner@example.com', 'a long enough password');
        $this->auth($owner)->attempt('owner@example.com', 'a long enough password', '1.1.1.1', '');
        $this->auth($other)->attempt('owner@example.com', 'a long enough password', '2.2.2.2', '');
        $me = $this->auth($owner)->user();

        $this->assertNotNull($this->auth($owner)->changePassword($me['id'], 'wrong', 'another long password', 'another long password', $me['device']));
        $this->assertNotNull($this->auth($owner)->changePassword($me['id'], 'a long enough password', 'short', 'short', $me['device']));
        $this->assertNull($this->auth($owner)->changePassword($me['id'], 'a long enough password', 'another long password', 'another long password', $me['device']));

        $this->assertNull($this->auth($other)->user());
        $fresh = [];
        $this->assertTrue($this->auth($fresh)->attempt('owner@example.com', 'another long password', '3.3.3.3', '')['ok']);
    }

    public function testCsrfTokensMustMatchExactly(): void
    {
        $session = [];
        $csrf = new Csrf($session);
        $token = $csrf->token();

        $this->assertSame(64, strlen($token));
        $this->assertSame($token, $session['_csrf_token']);
        $this->assertTrue($csrf->check($token));
        $this->assertFalse($csrf->check(''));
        $this->assertFalse($csrf->check(null));
        $this->assertFalse($csrf->check(['array']));
        $this->assertFalse($csrf->check(strrev($token)));

        $csrf->rotate();
        $this->assertFalse($csrf->check($token));
    }

    public function testOutputIsEscaped(): void
    {
        $this->assertSame('&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;', e('<script>alert("x")</script>'));
        $this->assertSame('O&apos;Brien', e("O'Brien"));
        $this->assertSame('', e(null));
    }

    public function testSocialLinksOnlyKeepHttpsAddresses(): void
    {
        $clean = Settings::cleanSocialLinks([
            ['platform' => 'Instagram', 'url' => 'https://instagram.com/example'],
            ['platform' => 'Behance', 'url' => 'javascript:alert(1)'],
            ['platform' => 'LinkedIn', 'url' => 'http://linkedin.com/in/example'],
            ['platform' => 'Website', 'url' => 'https://user:pass@example.com'],
            ['platform' => 'Myspace', 'url' => 'https://myspace.com/example'],
            ['platform' => 'Website', 'url' => ''],
        ]);
        $this->assertSame([['platform' => 'Instagram', 'url' => 'https://instagram.com/example']], $clean);
    }

    public function testThrottleCountsWithinTheWindowOnly(): void
    {
        $throttle = new Throttle($this->db, fn (): int => $this->now);
        $throttle->hit('contact:1.2.3.4');
        $throttle->hit('contact:1.2.3.4');
        $this->assertTrue($throttle->tooMany('contact:1.2.3.4', 2, 3600));
        $this->now += 3601;
        $this->assertFalse($throttle->tooMany('contact:1.2.3.4', 2, 3600));
    }
}
