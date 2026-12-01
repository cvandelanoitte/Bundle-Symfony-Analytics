<?php

declare(strict_types=1);

namespace Issl\AnalyticsBundle\Traffic;

/**
 * Sorts a request into human, bot or AI from what it declares about itself:
 * its User-Agent, its Accept-Language, the path it asks for. A bot that fully
 * imitates a browser cannot be told apart this way, and counts as human.
 */
final class TrafficClassifier
{
    /**
     * AI crawlers, assistants and agents, by the token in their User-Agent
     * (case ignored). Checked first: most also say "bot".
     */
    public const array AI_AGENTS = [
        'GPTBot', 'ChatGPT-User', 'OAI-SearchBot',
        'ClaudeBot', 'Claude-User', 'Claude-SearchBot', 'Claude-Web', 'anthropic-ai',
        'PerplexityBot', 'Perplexity-User',
        'GoogleOther', 'Google-CloudVertexBot', 'Google-NotebookLM', 'GoogleAgent-Mariner', 'Gemini-Deep-Research',
        'Meta-ExternalAgent', 'Meta-ExternalFetcher', 'Meta-WebIndexer', 'FacebookBot',
        'MistralAI-User', 'DeepSeekBot', 'GrokBot', 'xAI-Grok', 'cohere-ai', 'cohere-training-data-crawler',
        'Amazonbot', 'NovaAct', 'bedrockbot', 'Bytespider', 'TikTokSpider', 'CCBot', 'DuckAssistBot', 'YouBot',
        'PhindBot', 'Diffbot', 'AI2Bot', 'PanguBot', 'Timpibot', 'ImagesiftBot', 'Omgilibot', 'Webzio-Extended',
        'Kangaroo Bot', 'YandexAdditional', 'ChatGLM-Spider', 'FirecrawlAgent', 'Crawl4AI', 'img2dataset',
        'Andibot', 'Brightbot', 'Cotoyogi', 'iaskspider', 'SBIntuitionsBot', 'QuillBot', 'MyCentralAIScraperBot',
    ];

    /** Automated clients that present a browser's User-Agent with no bot-like word in it. */
    private const string AUTOMATED_BROWSERS = '/HeadlessChrome|PhantomJS|Puppeteer|Playwright|Selenium|Lighthouse/i';

    private const string BOT_TOKEN = '/[\w.\-]*(?:bot|crawler|crawl|spider|slurp)\b[\w.\-]*/i';

    /** Paths an app does not serve, which only vulnerability scanners ask for. */
    private const string PROBE_PATHS = '#/(\.env|\.git|\.aws|\.ssh|wp-|wordpress|phpmyadmin|cgi-bin|xmlrpc|actuator|boaform)|\.(php|asp|aspx|jsp|cgi|sql|bak)$#i';

    /** The first match wins: Chromium-based browsers also declare "Chrome" and "Safari". */
    private const array BROWSERS = [
        'Edg' => 'Edge',
        'OPR' => 'Opera',
        'SamsungBrowser' => 'Samsung Internet',
        'Firefox' => 'Firefox',
        'FxiOS' => 'Firefox',
        'CriOS' => 'Chrome',
        'Chrome' => 'Chrome',
        'Safari' => 'Safari',
    ];

    /** The first match wins: Android also declares "Linux", iOS also "Mac OS X". */
    private const array SYSTEMS = [
        'Windows' => 'Windows',
        'Android' => 'Android',
        'iPhone' => 'iOS',
        'iPad' => 'iOS',
        'CrOS' => 'ChromeOS',
        'Mac OS X' => 'macOS',
        'Linux' => 'Linux',
    ];

    public const int MAX_AGENT_LENGTH = 60;

    public function classify(?string $userAgent, ?string $acceptLanguage, string $path): ClassifiedTraffic
    {
        $userAgent = trim((string) $userAgent);

        $aiAgent = $this->aiAgentName($userAgent);
        if (null !== $aiAgent) {
            return new ClassifiedTraffic(TrafficClass::Ai, $aiAgent);
        }

        $bot = $this->botName($userAgent, $acceptLanguage, $path);
        if (null !== $bot) {
            return new ClassifiedTraffic(TrafficClass::Bot, $bot);
        }

        return new ClassifiedTraffic(
            TrafficClass::Human,
            $this->firstMatch(self::BROWSERS, $userAgent),
            $this->firstMatch(self::SYSTEMS, $userAgent),
            $this->device($userAgent),
        );
    }

    private function aiAgentName(string $userAgent): ?string
    {
        foreach (self::AI_AGENTS as $agent) {
            if (false !== stripos($userAgent, $agent)) {
                return $agent;
            }
        }

        return null;
    }

    private function botName(string $userAgent, ?string $acceptLanguage, string $path): ?string
    {
        if ('' === $userAgent) {
            return 'No user agent';
        }

        $declared = $this->declaredBotName($userAgent);
        if (null !== $declared) {
            return substr($declared, 0, self::MAX_AGENT_LENGTH);
        }

        // Browsers always send Accept-Language; scripts copying their User-Agent often do not.
        if ('' === trim((string) $acceptLanguage)) {
            return 'Spoofed browser';
        }

        return 1 === preg_match(self::PROBE_PATHS, $path) ? 'Vulnerability scanner' : null;
    }

    private function declaredBotName(string $userAgent): ?string
    {
        // Every browser still starts its User-Agent with one of these.
        if (!str_starts_with($userAgent, 'Mozilla/') && !str_starts_with($userAgent, 'Opera/')) {
            return $this->regexMatch('/^[\w.\-]+/', $userAgent) ?? 'Unknown client';
        }

        return $this->regexMatch(self::AUTOMATED_BROWSERS, $userAgent)
            ?? $this->compatibleName($userAgent)
            ?? $this->regexMatch(self::BOT_TOKEN, $userAgent)
            ?? (str_contains($userAgent, '+http') ? 'Unknown bot' : null);
    }

    /**
     * "(compatible; Name/1.0; +https://example.com/about)" is how crawlers
     * name themselves: that name, rather than a word of their address. An
     * old browser says "compatible;" too, without the link.
     */
    private function compatibleName(string $userAgent): ?string
    {
        return str_contains($userAgent, '+http') && 1 === preg_match('/compatible;\s*([\w.\-]+)/', $userAgent, $match) ? $match[1] : null;
    }

    /**
     * @param non-empty-string $pattern
     */
    private function regexMatch(string $pattern, string $subject): ?string
    {
        return 1 === preg_match($pattern, $subject, $match) ? $match[0] : null;
    }

    /**
     * @param array<string, string> $patterns
     */
    private function firstMatch(array $patterns, string $userAgent): string
    {
        foreach ($patterns as $token => $name) {
            if (str_contains($userAgent, $token)) {
                return $name;
            }
        }

        return 'Other';
    }

    private function device(string $userAgent): string
    {
        if (str_contains($userAgent, 'iPad') || str_contains($userAgent, 'Tablet')) {
            return 'Tablet';
        }

        if (str_contains($userAgent, 'Mobi') || str_contains($userAgent, 'iPhone')) {
            return 'Mobile';
        }

        return str_contains($userAgent, 'Android') ? 'Tablet' : 'Desktop';
    }
}
