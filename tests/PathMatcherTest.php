<?php

declare(strict_types=1);

namespace GateDock\Tests;

use GateDock\Exception\GrantsUnavailableException;
use GateDock\Permission\PathMatcher;
use GateDock\Principal;
use PHPUnit\Framework\TestCase;

final class PathMatcherTest extends TestCase
{
    public function testExactAndWildcardMatching(): void
    {
        $this->assertTrue(PathMatcher::match('/Accounting/800101', '/Accounting/800101'));
        $this->assertFalse(PathMatcher::match('/Accounting/800101', '/Accounting/800102'));
        $this->assertTrue(PathMatcher::match('/Accounting/*', '/Accounting'));
        $this->assertTrue(PathMatcher::match('/Accounting/*', '/Accounting/800101'));
        $this->assertFalse(PathMatcher::match('/Accounting/*', '/AccountingX'));
        $this->assertTrue(PathMatcher::match('/*', '/Accounting/800101'));
        $this->assertTrue(PathMatcher::match('/Routes/billing/api/*', '/Routes/billing/api/add'));
        $this->assertFalse(PathMatcher::match('/Routes/billing', '/Routes/billing/api'));
        $this->assertTrue(PathMatcher::anyMatch(['/Networking/*', '/Accounting/800101'], '/Accounting/800101'));
    }

    public function testPrincipalCanUsesLoadedGrants(): void
    {
        $principal = Principal::fromClaims([
            'sub' => 'usr_alice',
            'preferred_username' => 'alice',
            'gd_caller_type' => 'user',
        ]);
        $this->expectException(GrantsUnavailableException::class);
        $principal->can('/Accounting/800101');
    }

    public function testPrincipalCanAfterGrantsLoaded(): void
    {
        $principal = Principal::fromClaims([
            'sub' => 'usr_alice',
            'preferred_username' => 'alice',
            'gd_caller_type' => 'user',
        ])->withGrants(['/Accounting/*']);
        $this->assertTrue($principal->can('/Accounting/800101'));
        $this->assertFalse($principal->can('/Networking/1'));
    }
}
