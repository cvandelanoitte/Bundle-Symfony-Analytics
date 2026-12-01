<?php

declare(strict_types=1);

namespace Issl\AnalyticsBundle\Tests\Unit\Traffic;

use Issl\AnalyticsBundle\Traffic\ClassifiedTraffic;
use Issl\AnalyticsBundle\Traffic\TrafficClass;
use Issl\AnalyticsBundle\Traffic\TrafficClassifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Real User-Agents, sorted.
 */
final class TrafficClassifierTest extends TestCase
{
    private const string LANGUAGE = 'fr-FR,fr;q=0.9,en;q=0.8';

    /**
     * @return iterable<string, array{string, ClassifiedTraffic}>
     */
    public static function browsers(): iterable
    {
        yield 'Chrome on Windows' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36', new ClassifiedTraffic(TrafficClass::Human, 'Chrome', 'Windows', 'Desktop')];
        yield 'Edge on Windows' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36 Edg/142.0.0.0', new ClassifiedTraffic(TrafficClass::Human, 'Edge', 'Windows', 'Desktop')];
        yield 'Opera on Linux' => ['Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36 OPR/124.0.0.0', new ClassifiedTraffic(TrafficClass::Human, 'Opera', 'Linux', 'Desktop')];
        yield 'Firefox on macOS' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 15.6; rv:145.0) Gecko/20100101 Firefox/145.0', new ClassifiedTraffic(TrafficClass::Human, 'Firefox', 'macOS', 'Desktop')];
        yield 'Safari on an iPhone' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_6 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.6 Mobile/15E148 Safari/604.1', new ClassifiedTraffic(TrafficClass::Human, 'Safari', 'iOS', 'Mobile')];
        yield 'Chrome on an iPad' => ['Mozilla/5.0 (iPad; CPU OS 18_6 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) CriOS/142.0.7444.46 Mobile/15E148 Safari/604.1', new ClassifiedTraffic(TrafficClass::Human, 'Chrome', 'iOS', 'Tablet')];
        yield 'Firefox on an iPhone' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_6 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) FxiOS/145.0 Mobile/15E148 Safari/605.1.15', new ClassifiedTraffic(TrafficClass::Human, 'Firefox', 'iOS', 'Mobile')];
        yield 'Samsung Internet on Android' => ['Mozilla/5.0 (Linux; Android 15; SM-S921B) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/28.0 Chrome/130.0.0.0 Mobile Safari/537.36', new ClassifiedTraffic(TrafficClass::Human, 'Samsung Internet', 'Android', 'Mobile')];
        yield 'Brave on Android' => ['Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Mobile Safari/537.36', new ClassifiedTraffic(TrafficClass::Human, 'Chrome', 'Android', 'Mobile')];
        yield 'Chrome on an Android tablet' => ['Mozilla/5.0 (Linux; Android 14; SM-X710) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36', new ClassifiedTraffic(TrafficClass::Human, 'Chrome', 'Android', 'Tablet')];
        yield 'Chrome on a Chromebook' => ['Mozilla/5.0 (X11; CrOS x86_64 14541.0.0) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36', new ClassifiedTraffic(TrafficClass::Human, 'Chrome', 'ChromeOS', 'Desktop')];
        yield 'a tablet that says so' => ['Mozilla/5.0 (Linux; U; Tablet; rv:1.0) Gecko/20100101 Firefox/120.0', new ClassifiedTraffic(TrafficClass::Human, 'Firefox', 'Linux', 'Tablet')];
        yield 'an unknown browser' => ['Mozilla/5.0 (X11; FreeBSD amd64) Gecko/20100101 Lynxy/1.0', new ClassifiedTraffic(TrafficClass::Human, 'Other', 'Other', 'Desktop')];
        yield 'Opera, the old one' => ['Opera/9.80 (Windows NT 6.1) Presto/2.12.388 Version/12.18', new ClassifiedTraffic(TrafficClass::Human, 'Other', 'Windows', 'Desktop')];
        yield 'an old browser, "compatible" without a link' => ['Mozilla/4.0 (compatible; MSIE 8.0; Windows NT 6.1; Trident/4.0)', new ClassifiedTraffic(TrafficClass::Human, 'Other', 'Windows', 'Desktop')];
    }

    #[DataProvider('browsers')]
    public function testTellsTheBrowserTheSystemAndTheDeviceOfAHuman(string $userAgent, ClassifiedTraffic $expected): void
    {
        self::assertEquals($expected, (new TrafficClassifier())->classify($userAgent, self::LANGUAGE, '/'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function aiAgents(): iterable
    {
        yield 'OpenAI\'s crawler' => ['Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; GPTBot/1.2; +https://openai.com/gptbot)', 'GPTBot'];
        yield 'ChatGPT browsing for someone' => ['Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; ChatGPT-User/1.0; +https://openai.com/bot', 'ChatGPT-User'];
        yield 'OpenAI\'s search' => ['Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; OAI-SearchBot/1.0; +https://openai.com/searchbot', 'OAI-SearchBot'];
        yield 'Anthropic\'s crawler' => ['Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; ClaudeBot/1.0; +claudebot@anthropic.com)', 'ClaudeBot'];
        yield 'Claude for someone' => ['Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; Claude-User/1.0; +Claude-User@anthropic.com)', 'Claude-User'];
        yield 'Perplexity' => ['Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; PerplexityBot/1.0; +https://perplexity.ai/perplexitybot)', 'PerplexityBot'];
        yield 'Meta' => ['meta-externalagent/1.1 (+https://developers.facebook.com/docs/sharing/webmasters/crawler)', 'Meta-ExternalAgent'];
        yield 'Amazon' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/600.2.5 (KHTML, like Gecko) Version/8.0.2 Safari/600.2.5 (Amazonbot/0.1; +https://developer.amazon.com/support/amazonbot)', 'Amazonbot'];
        yield 'ByteDance' => ['Mozilla/5.0 (Linux; Android 5.0) AppleWebKit/537.36 (KHTML, like Gecko) Mobile Safari/537.36 (compatible; Bytespider; spider-feedback@bytedance.com)', 'Bytespider'];
        yield 'Common Crawl' => ['CCBot/2.0 (https://commoncrawl.org/faq/)', 'CCBot'];
        yield 'Mistral' => ['Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; MistralAI-User/1.0; +https://docs.mistral.ai/robots)', 'MistralAI-User'];
        yield 'Firecrawl, behind many agents' => ['Mozilla/5.0 (compatible; FirecrawlAgent/1.0; +https://firecrawl.dev)', 'FirecrawlAgent'];
        yield 'Google, besides its search' => ['Mozilla/5.0 (compatible; GoogleOther)', 'GoogleOther'];
        yield 'Yandex\'s language model' => ['Mozilla/5.0 (compatible; YandexAdditionalBot/3.0; +http://yandex.com/bots)', 'YandexAdditional'];
    }

    #[DataProvider('aiAgents')]
    public function testNamesTheAiAgentsFirst(string $userAgent, string $agent): void
    {
        self::assertEquals(new ClassifiedTraffic(TrafficClass::Ai, $agent), (new TrafficClassifier())->classify($userAgent, null, '/'));
    }

    /**
     * @return iterable<string, array{?string, ?string, string, string}>
     */
    public static function bots(): iterable
    {
        $chrome = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36';

        yield 'Google\'s search' => ['Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)', null, '/', 'Googlebot'];
        yield 'Bing' => ['Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm) Chrome/116.0.1938.76 Safari/537.36', self::LANGUAGE, '/', 'bingbot'];
        yield 'Yahoo' => ['Mozilla/5.0 (compatible; Yahoo! Slurp; http://help.yahoo.com/help/us/ysearch/slurp)', null, '/', 'Slurp'];
        yield 'a crawler that names itself' => ['Mozilla/5.0 (compatible; Barkrowler/0.9; +https://babbar.tech/crawler)', self::LANGUAGE, '/', 'Barkrowler'];
        yield 'a crawler named elsewhere' => ['Mozilla/5.0 (Windows NT 6.1; Win64; x64; +http://url-classification.io/wiki/index.php?title=URL_server_crawler) KStandBot/1.0', self::LANGUAGE, '/', 'URL_server_crawler'];
        yield 'a crawler with no name' => ['Mozilla/5.0 (+https://example.com/about)', self::LANGUAGE, '/', 'Unknown bot'];
        yield 'a headless Chrome' => ['Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/142.0.0.0 Safari/537.36', self::LANGUAGE, '/', 'HeadlessChrome'];
        yield 'Lighthouse' => [$chrome.' Chrome-Lighthouse', self::LANGUAGE, '/', 'Lighthouse'];
        yield 'curl' => ['curl/8.5.0', null, '/', 'curl'];
        yield 'a script' => ['python-requests/2.32.3', null, '/', 'python-requests'];
        yield 'a client of no word' => ['  ', null, '/', 'No user agent'];
        yield 'nothing at all' => [null, null, '/', 'No user agent'];
        yield 'a client of signs only' => ['(+_+)', null, '/', 'Unknown client'];
        yield 'a browser without a language' => [$chrome, ' ', '/', 'Spoofed browser'];
        yield 'a scanner after the secrets' => [$chrome, self::LANGUAGE, '/.env', 'Vulnerability scanner'];
        yield 'a scanner after WordPress' => [$chrome, self::LANGUAGE, '/wp-login.php', 'Vulnerability scanner'];
        yield 'a scanner after a backup' => [$chrome, self::LANGUAGE, '/db.sql', 'Vulnerability scanner'];
        yield 'a name of no end' => ['Mozilla/5.0 (compatible; '.str_repeat('Very', 20).'Bot/1.0)', null, '/', substr(str_repeat('Very', 20).'Bot/1.0', 0, TrafficClassifier::MAX_AGENT_LENGTH)];
    }

    #[DataProvider('bots')]
    public function testNamesTheOtherBots(?string $userAgent, ?string $language, string $path, string $bot): void
    {
        self::assertEquals(new ClassifiedTraffic(TrafficClass::Bot, $bot), (new TrafficClassifier())->classify($userAgent, $language, $path));
    }

    public function testTakesAPageOfTheAppForAPage(): void
    {
        $traffic = (new TrafficClassifier())->classify('Mozilla/5.0 (X11; Linux x86_64; rv:145.0) Gecko/20100101 Firefox/145.0', self::LANGUAGE, '/tracks/0190b4a2/edit');

        self::assertSame(TrafficClass::Human, $traffic->class);
    }
}
