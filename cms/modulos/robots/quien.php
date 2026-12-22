<?php
declare(strict_types=1);
/* Quién es: robots de buscadores e IA, y personas que llegan desde una IA o un buscador. Igual que el módulo robots de la base. */

const CMS_ROBOTS = [
    // [patrón en el user-agent, nombre, familia]
    ['Googlebot', 'Googlebot', 'Google'], ['Google-Extended', 'Google-Extended', 'Google'], ['GoogleOther', 'GoogleOther', 'Google'],
    ['Google-InspectionTool', 'Google Inspection', 'Google'], ['Storebot-Google', 'Google Shopping', 'Google'], ['AdsBot-Google', 'Google Ads', 'Google'],
    ['bingbot', 'Bingbot', 'Bing'], ['BingPreview', 'Bing Preview', 'Bing'],
    ['GPTBot', 'GPTBot', 'OpenAI'], ['OAI-SearchBot', 'OAI-SearchBot', 'OpenAI'], ['ChatGPT-User', 'ChatGPT', 'OpenAI'],
    ['ClaudeBot', 'ClaudeBot', 'Anthropic'], ['Claude-User', 'Claude', 'Anthropic'], ['Claude-SearchBot', 'Claude-SearchBot', 'Anthropic'], ['anthropic-ai', 'Anthropic', 'Anthropic'],
    ['PerplexityBot', 'PerplexityBot', 'Perplexity'], ['Perplexity-User', 'Perplexity', 'Perplexity'],
    ['Applebot', 'Applebot', 'Apple'], ['meta-externalagent', 'Meta AI', 'Meta'], ['facebookexternalhit', 'Facebook', 'Meta'],
    ['DuckDuckBot', 'DuckDuckBot', 'DuckDuckGo'], ['DuckAssistBot', 'DuckAssist', 'DuckDuckGo'], ['YandexBot', 'YandexBot', 'Yandex'],
    ['Bytespider', 'Bytespider', 'ByteDance'], ['Amazonbot', 'Amazonbot', 'Amazon'], ['MistralAI', 'MistralAI', 'Mistral'],
    ['cohere-ai', 'Cohere', 'Cohere'], ['CCBot', 'CommonCrawl', 'CommonCrawl'], ['AhrefsBot', 'AhrefsBot', 'SEO'], ['SemrushBot', 'SemrushBot', 'SEO'],
    ['MJ12bot', 'Majestic', 'SEO'], ['DotBot', 'DotBot', 'SEO'],
];

const CMS_ROBOTS_RE = '/(bot|crawl|spider|slurp|fetch|gpt|claude|anthropic|perplexity|google-|googleother|applebot|meta-external|facebookexternal|duckassist|mistral|cohere|bytespider|amazon|copilot|python|curl|wget|headless)/i';

/** [nombre, familia] si es un robot conocido u otro robot; null si parece una persona. */
function cms_robot_quien(string $ua): ?array
{
    foreach (CMS_ROBOTS as [$pat, $nombre, $fam]) if (stripos($ua, $pat) !== false) return [$nombre, $fam];
    if ($ua === '' || preg_match(CMS_ROBOTS_RE, $ua)) return [$ua === '' ? 'Sin nombre' : 'Otro robot', 'Otros'];
    return null;
}

/** Si una persona llega desde una IA o un buscador: [nombre, familia]; si no, null. */
function cms_origen_ia(string $referer, string $query): ?array
{
    $mapa = ['chatgpt.com' => 'ChatGPT', 'openai.com' => 'ChatGPT', 'perplexity' => 'Perplexity', 'copilot.microsoft' => 'Copilot',
        'gemini.google' => 'Gemini', 'claude.ai' => 'Claude', 'meta.ai' => 'Meta AI', 'deepseek' => 'DeepSeek', 'grok.com' => 'Grok'];
    foreach ($mapa as $k => $n) if (stripos($referer, $k) !== false) return [$n, 'IA'];
    if (preg_match('/utm_source=(chatgpt|perplexity|copilot|gemini|claude)/i', $query, $m)) return [ucfirst(strtolower($m[1])), 'IA'];
    foreach (['google.' => 'Google', 'bing.com' => 'Bing', 'duckduckgo' => 'DuckDuckGo', 'yahoo.' => 'Yahoo', 'ecosia' => 'Ecosia'] as $k => $n) {
        if (stripos($referer, $k) !== false) return [$n, 'Buscador'];
    }
    return null;
}
