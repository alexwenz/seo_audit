<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Core\Site;

use PHPUnit\Framework\TestCase;
use SeoAudit\Core\Site\RobotsTxt;

final class RobotsTxtTest extends TestCase
{
    public function testSpecificAgentBlocked(): void
    {
        self::assertSame(['GPTBot'], RobotsTxt::blockedAgents("User-agent: GPTBot\nDisallow: /", RobotsTxt::AI_AGENTS));
    }

    public function testWildcardBlocksAll(): void
    {
        self::assertSame(RobotsTxt::AI_AGENTS, RobotsTxt::blockedAgents("User-agent: *\nDisallow: /", RobotsTxt::AI_AGENTS));
    }

    public function testPartialDisallowIsNotBlocked(): void
    {
        self::assertSame([], RobotsTxt::blockedAgents("User-agent: *\nDisallow: /admin", RobotsTxt::AI_AGENTS));
    }

    public function testOwnGroupWithAllowOverridesWildcard(): void
    {
        $robots = "User-agent: *\nDisallow: /\n\nUser-agent: GPTBot\nAllow: /\n";
        $blocked = RobotsTxt::blockedAgents($robots, RobotsTxt::AI_AGENTS);
        self::assertNotContains('GPTBot', $blocked);
        self::assertContains('ClaudeBot', $blocked);
    }

    public function testEmptyText(): void
    {
        self::assertSame([], RobotsTxt::blockedAgents('', RobotsTxt::AI_AGENTS));
    }

    public function testConsecutiveUserAgentLinesShareGroup(): void
    {
        self::assertSame(['GPTBot', 'CCBot'], RobotsTxt::blockedAgents("User-agent: GPTBot\nUser-agent: CCBot\nDisallow: /\n", RobotsTxt::AI_AGENTS));
    }

    public function testCaseInsensitiveAndComments(): void
    {
        self::assertSame(['GPTBot'], RobotsTxt::blockedAgents("# KI\nuser-AGENT: gptbot # x\nDISALLOW: / # alles\n", RobotsTxt::AI_AGENTS));
    }

    public function testLongestMatchWins(): void
    {
        self::assertSame([], RobotsTxt::blockedAgents("User-agent: GPTBot\nDisallow: /\nAllow: /\n", ['GPTBot']));
        self::assertSame(['GPTBot'], RobotsTxt::blockedAgents("User-agent: GPTBot\nAllow: /\nDisallow: /*\n", ['GPTBot']));
    }

    public function testDeepPathDecidesNotRootOnly(): void
    {
        self::assertSame(['GPTBot'], RobotsTxt::blockedAgents("User-agent: GPTBot\nDisallow: /\nAllow: /$\n", ['GPTBot']));
        self::assertSame([], RobotsTxt::blockedAgents("User-agent: GPTBot\nDisallow: /$\n", ['GPTBot']));
    }

    public function testProductTokenWithVersion(): void
    {
        self::assertSame(['GPTBot'], RobotsTxt::blockedAgents("User-agent: GPTBot/1.0\nDisallow: /\n", RobotsTxt::AI_AGENTS));
        $robots = "User-agent: *\nDisallow: /\n\nUser-agent: GPTBot/1.0\nAllow: /\n";
        self::assertNotContains('GPTBot', RobotsTxt::blockedAgents($robots, RobotsTxt::AI_AGENTS));
    }

    public function testEmptyDisallowAllowsAndOtherAgentsUnaffected(): void
    {
        self::assertSame([], RobotsTxt::blockedAgents("User-agent: GPTBot\nDisallow:\n\nUser-agent: Googlebot\nDisallow: /\n", RobotsTxt::AI_AGENTS));
    }

    public function testClaudeAgentsAreClassifiedByPurpose(): void
    {
        self::assertContains('ClaudeBot', RobotsTxt::TRAINING_AGENTS);
        self::assertNotContains('ClaudeBot', RobotsTxt::SEARCH_AGENTS);
        self::assertContains('Claude-SearchBot', RobotsTxt::SEARCH_AGENTS);
        self::assertContains('Claude-User', RobotsTxt::SEARCH_AGENTS);
        foreach (['ClaudeBot', 'Claude-SearchBot', 'Claude-User'] as $agent) {
            self::assertContains($agent, RobotsTxt::AI_AGENTS);
        }
        self::assertSame(['Claude-SearchBot'], RobotsTxt::blockedAgents("User-agent: Claude-SearchBot\nDisallow: /\n", RobotsTxt::AI_AGENTS));
    }
}
