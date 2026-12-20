# Contributing to FB2Mate Universal API

Thanks for your interest in improving this project! Everyone is welcome to contribute, whether you fix a bug, update an extraction pattern, improve the docs, or suggest an idea.

## Ways to contribute

- 🐛 **Report bugs**: extraction stopped working, wrong JSON, crashes, etc.
- 🔧 **Fix extraction**: Facebook changes its page structure often. Updating the regex patterns in `parseHtmlForLinks()` is the most valuable contribution.
- ✨ **Suggest or add features**
- 📚 **Improve docs**: fix typos, clarify the README, add client examples for more languages (Ruby, Rust, Swift, Kotlin, Dart, etc.)
- 🧪 **Test** on different PHP versions and hosting environments

## Reporting issues

Before opening an issue, search existing issues to avoid duplicates. Please include:

1. The (public) Facebook URL type you tried (`/watch?v=`, `/reel/`, `/videos/`, `fb.watch`, etc.). Never share private video links.
2. The full JSON response you received, including `error.code`
3. Your PHP version and whether `curl` is enabled
4. Steps to reproduce

**Never paste real API keys, secrets, or cookies in an issue.**

## Development setup

```bash
git clone https://github.com/<your-username>/<repo>.git
cd <repo>
cp config.example.php config.local.php   # optional
php -S localhost:8000                    # PHP 7.4+ with the curl extension
```

Test it:

```bash
curl -G "http://localhost:8000/api/v1.php" \
  --data-urlencode "url=https://www.facebook.com/watch?v=123456789"
```

Check syntax before committing:

```bash
php -l api/v1.php
```

## Pull request workflow

1. **Fork** the repository
2. Create a branch from `main`:
   ```bash
   git checkout -b fix/update-hd-pattern
   ```
3. Make your changes (keep them focused: one fix or feature per PR)
4. Test locally with at least one public video URL
5. Commit with a clear message:
   ```bash
   git commit -m "Fix: update HD extraction pattern"
   ```
6. Push and open a **Pull Request** describing:
   - what changed and why
   - how you tested it
   - any breaking changes (there should be none, see below)

### Commit message prefixes

`Add:` new feature · `Fix:` bug fix · `Update:` pattern/dependency change · `Docs:` documentation · `Refactor:` no behavior change

## Project rules

- **Single file.** Keep `api/v1.php` self-contained with no Composer or external dependencies.
- **Backward compatible.** Do not rename or remove existing JSON fields or error codes. New fields are fine.
- **PHP 7.4+ compatible.** Avoid syntax that requires PHP 8 (e.g. `match`, `never`, named arguments, `str_contains`).
- **Secure by default.** No hard-coded secrets. Validate all input. Never add features that fetch arbitrary non-Facebook URLs.
- **Consistent responses.** Every response uses the standard envelope:
  `{"success": ..., "data": ...}` or `{"success": false, "error": {"code": ..., "message": ...}}`.
- **Code style.** 4 spaces, PSR-12 style, type hints where possible, short comments for non-obvious logic.
- **Docs.** If you change behavior or add a parameter, update `README.md`.

## Legal and ethical use

This project is for educational and personal use. Do not submit changes designed to bypass authentication, access private content, or circumvent Facebook's security measures. Scraping may violate Facebook's Terms of Service, and users are responsible for how they use the tool.

## Code of conduct

Be respectful and constructive. Harassment, discrimination, and personal attacks are not tolerated. Assume good intent and help newcomers.

## Questions?

Open a GitHub issue or reach the maintainer: Saieed Rahman, SidMan Labs, [WhatsApp](https://wa.me/97466489944).

Thank you for contributing! 🎉
