/**
 * Workaround for docmd 0.11.0-beta.0: the RSS feed generator joins `url` and `base`,
 * while the sitemap and SEO plugins treat `url` as the full site root. With
 * `url: 'https://usetrmnl.github.io/larapaper'` and `base: '/larapaper/'` the feed links
 * become `.../larapaper/larapaper/...`. Remove this script once docmd fixes the feed URLs.
 */
import { existsSync, readFileSync, writeFileSync } from 'node:fs';

const feedPath = new URL('../site/posts/feed.xml', import.meta.url);

if (existsSync(feedPath)) {
  const feed = readFileSync(feedPath, 'utf8');
  writeFileSync(feedPath, feed.replaceAll('/larapaper/larapaper/', '/larapaper/'));
}
