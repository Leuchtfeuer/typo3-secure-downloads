<?php

/*
 * This file is part of the "Secure Downloads" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 *
 * (c) Dev <dev@Leuchtfeuer.com>, Leuchtfeuer Digital Marketing
 */

namespace Leuchtfeuer\SecureDownloads\Tests\Unit\Factory;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Leuchtfeuer\SecureDownloads\Domain\Transfer\ExtensionConfiguration;
use Leuchtfeuer\SecureDownloads\Domain\Transfer\Token\DefaultToken;
use Leuchtfeuer\SecureDownloads\Factory\SecureLinkFactory;
use Leuchtfeuer\SecureDownloads\Registry\TokenRegistry;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\EventDispatcher\EventDispatcher;

#[AllowMockObjectsWithoutExpectations]
class SecureLinkFactoryTest extends TestCase
{
    private const ENCRYPTION_KEY = 'my-secret-key-that-is-long-enough-for-hs256';

    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] = self::ENCRYPTION_KEY;
        $GLOBALS['EXEC_TIME'] = time();
        TokenRegistry::register('tx_securedownloads_default', DefaultToken::class, 0, false);
    }

    private function createSecureLinkFactory(): SecureLinkFactory
    {
        $extensionConfiguration = $this->getMockBuilder(ExtensionConfiguration::class)
            ->disableOriginalConstructor()
            ->onlyMethods([])
            ->getMock();

        $eventDispatcher = $this->createMock(EventDispatcher::class);
        $eventDispatcher->method('dispatch')->willReturnArgument(0);

        return new SecureLinkFactory($eventDispatcher, $extensionConfiguration, new Context());
    }

    private function decodeUrl(string $url): \stdClass
    {
        [, $jwtWithPrefix] = explode('/', $url);

        return JWT::decode(substr($jwtWithPrefix, strlen('sdl-')), new Key(self::ENCRYPTION_KEY, 'HS256'));
    }

    public function testWithMethodsDoNotChangeTheFactoryTheyAreCalledOn(): void
    {
        $expiry = time() + 3600;
        $secureLinkFactory = $this->createSecureLinkFactory();
        $defaultExpiry = $this->decodeUrl($secureLinkFactory->withResourceUri('fileadmin/secure/default.pdf')->getUrl())->exp;

        $customUrl = $secureLinkFactory
            ->withResourceUri('fileadmin/secure/invoice.pdf')
            ->withUser(29)
            ->withPage(89)
            ->withGroups([12])
            ->withLinkTimeout($expiry)
            ->getUrl();

        $customPayload = $this->decodeUrl($customUrl);
        self::assertSame(29, $customPayload->user);
        self::assertSame(89, $customPayload->page);
        self::assertSame([12], $customPayload->groups);
        self::assertSame($expiry, $customPayload->exp);

        $laterPayload = $this->decodeUrl($secureLinkFactory->withResourceUri('fileadmin/secure/other.pdf')->getUrl());
        self::assertSame(0, $laterPayload->user);
        self::assertSame(0, $laterPayload->page);
        self::assertNotSame([12], $laterPayload->groups);
        self::assertSame($defaultExpiry, $laterPayload->exp);
    }

    public function testWithUserOnlyAffectsTheReturnedFactory(): void
    {
        $secureLinkFactory = $this->createSecureLinkFactory()->withResourceUri('fileadmin/secure/invoice.pdf');
        $userFactory = $secureLinkFactory->withUser(29);

        self::assertSame(29, $this->decodeUrl($userFactory->getUrl())->user);
        self::assertSame(0, $this->decodeUrl($secureLinkFactory->getUrl())->user);
    }

    public function testLinkTimeoutIsAppliedWhenTheSameFileWasLinkedBefore(): void
    {
        $expiry = time() + 3600;
        $secureLinkFactory = $this->createSecureLinkFactory();
        $secureLinkFactory->withResourceUri('fileadmin/secure/invoice.pdf')->getUrl();

        $url = $secureLinkFactory->withResourceUri('fileadmin/secure/invoice.pdf')->withLinkTimeout($expiry)->getUrl();

        self::assertSame($expiry, $this->decodeUrl($url)->exp);
    }

    public function testLinksForDifferentUserAndGroupCombinationsAreNotMixedUp(): void
    {
        $secureLinkFactory = $this->createSecureLinkFactory()->withResourceUri('fileadmin/secure/invoice.pdf');

        $firstUrl = $secureLinkFactory->withUser(1)->withGroups([23])->getUrl();
        $secondUrl = $secureLinkFactory->withUser(12)->withGroups([3])->getUrl();

        self::assertSame(1, $this->decodeUrl($firstUrl)->user);
        self::assertSame(12, $this->decodeUrl($secondUrl)->user);
        self::assertSame([3], $this->decodeUrl($secondUrl)->groups);
    }
}
