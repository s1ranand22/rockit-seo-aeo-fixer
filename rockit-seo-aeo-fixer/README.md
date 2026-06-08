# RockIt SEO & AEO Auto-Fixer

AI-powered SEO, AEO and PageSpeed fixer for WordPress. No API keys needed.

## Description

RockIt SEO & AEO Auto-Fixer uses Claude AI (via the RockIt Web service) to analyze your WordPress posts and pages and automatically fix common SEO and Answer Engine Optimization issues — right inside the Gutenberg editor.

**Features:**
- AI-powered meta title and description generation
- Compatible with Yoast SEO, AIOSEO, Rank Math and SureRank
- FAQPage JSON-LD schema for AEO / featured snippets
- Article schema for blog posts
- PageSpeed analysis with real Core Web Vitals (FCP, LCP, CLS, TBT)
- Before/after score comparison
- No API keys required — powered by [rockit-web.in](https://rockit-web.in)

## Plugin Directory

[wordpress.org/plugins/rockit-seo-aeo-fixer](https://wordpress.org/plugins/rockit-seo-aeo-fixer)

## Development

### Prerequisites
- Node.js 18+
- npm

### Build
```bash
npm install
npm run build
```

This compiles `src/index.jsx` → `build/index.js` using `@wordpress/scripts`.

### File Structure
```
rockit-seo-aeo-fixer/
├── src/
│   └── index.jsx          # React source (this file)
├── build/
│   ├── index.js           # Compiled output (committed for WP.org)
│   └── index.asset.php    # Auto-generated dependency manifest
├── languages/             # Translation files (auto-loaded by WordPress)
├── rockit-seo-aeo-fixer.php  # Main plugin file
└── readme.txt             # WordPress.org readme
```

## External Services

This plugin connects to [rockit-web.in/plugin-api/](https://rockit-web.in/plugin-api/) to perform AI analysis and PageSpeed testing. See the [Privacy Policy](https://rockit-web.in/privacy) and [Terms of Service](https://rockit-web.in/terms).

## License

GPL v2 or later — see [LICENSE](https://www.gnu.org/licenses/gpl-2.0.html)
