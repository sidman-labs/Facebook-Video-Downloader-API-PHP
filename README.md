<p align="center">
  <a href="https://fb2mate.rf.gd" target="_blank">
    <img src="https://img.shields.io/badge/🔗%20Live%20Demo-fb2mate.rf.gd-1877F2?style=for-the-badge&logo=googlechrome&logoColor=white" alt="Live Demo — fb2mate.rf.gd">
  </a>
</p>

<p align="center">
  <img src="https://img.shields.io/badge/PHP-8.x-777BB4?style=for-the-badge&logo=php&logoColor=white" alt="PHP">
  <img src="https://img.shields.io/badge/MySQL-MariaDB-4479A1?style=for-the-badge&logo=mysql&logoColor=white" alt="MySQL">
  <img src="https://img.shields.io/badge/Version-2.0-1877F2?style=for-the-badge" alt="Version">
  <img src="https://img.shields.io/badge/License-MIT-green?style=for-the-badge" alt="License">
</p>

# FB2Mate Universal API

Single-file PHP REST API that returns Facebook video download links (SD/HD) as JSON.
Any language that can make an HTTP request can use it.

## Setup
1. Upload the `api/` folder (`api/v1.php`) to any PHP 7.4+ host (needs the `curl` extension).
2. (Optional) copy `config.example.php` to `config.local.php` (in the repo root, next to the `api/` folder) and set your keys, or use environment variables.
3. If no `API_KEYS` are set, the API is open but rate-limited (30 req/min per IP).

## Request
`GET /api/v1.php?url=<facebook_url>`  
`POST /api/v1.php` with form field `url` or JSON `{"url": "..."}`

Auth (only if keys are configured): `X-API-Key: KEY` or `Authorization: Bearer KEY`

## Response
Success `200`:
```json
{
  "success": true,
  "data": {
    "video_id": "123456789",
    "title": "Video title",
    "thumbnail": "https://...",
    "method": "fb_scrape",
    "links": [
      {"quality": "hd", "url": "https://...", "label": "Download HD"},
      {"quality": "sd", "url": "https://...", "label": "Download SD"}
    ]
  },
  "meta": {"version": "1.1.0", "timestamp": "2026-12-20T10:00:00+00:00"}
}
```
Error:
```json
{"success": false, "error": {"code": "invalid_url", "message": "..."}, "meta": {...}}
```

| HTTP | code | meaning |
|---|---|---|
| 400 | `missing_url` / `invalid_url` | bad input |
| 401 | `unauthorized` | bad/missing key |
| 405 | `method_not_allowed` | use GET/POST |
| 422 | `extraction_failed` | private video or Facebook blocked it |
| 429 | `rate_limited` | slow down (see `Retry-After`) |
| 500 | `internal_error` | server error |

## Examples

**cURL**
```bash
curl -G "https://yourdomain.com/api/v1.php" \
  --data-urlencode "url=https://www.facebook.com/watch?v=123456789" \
  -H "X-API-Key: YOUR_KEY"
```

**Python**
```python
import requests
r = requests.get("https://yourdomain.com/api/v1.php",
                 params={"url": "https://www.facebook.com/watch?v=123456789"},
                 headers={"X-API-Key": "YOUR_KEY"}, timeout=30)
print(r.json()["data"]["links"])
```

**JavaScript / Node 18+**
```js
const u = new URL("https://yourdomain.com/api/v1.php");
u.searchParams.set("url", "https://www.facebook.com/watch?v=123456789");
const res = await fetch(u, { headers: { "X-API-Key": "YOUR_KEY" } });
console.log((await res.json()).data.links);
```

**PHP**
```php
$ch = curl_init("https://yourdomain.com/api/v1.php?url=" . urlencode($fbUrl));
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ["X-API-Key: YOUR_KEY"]]);
$data = json_decode(curl_exec($ch), true);
```

**Java (11+)**
```java
HttpClient c = HttpClient.newHttpClient();
HttpRequest req = HttpRequest.newBuilder()
    .uri(URI.create("https://yourdomain.com/api/v1.php?url=" + URLEncoder.encode(fbUrl, UTF_8)))
    .header("X-API-Key", "YOUR_KEY").build();
System.out.println(c.send(req, HttpResponse.BodyHandlers.ofString()).body());
```

**Go**
```go
req, _ := http.NewRequest("GET", "https://yourdomain.com/api/v1.php?url="+url.QueryEscape(fbURL), nil)
req.Header.Set("X-API-Key", "YOUR_KEY")
resp, _ := http.DefaultClient.Do(req)
defer resp.Body.Close()
body, _ := io.ReadAll(resp.Body)
fmt.Println(string(body))
```

**C#**
```csharp
var http = new HttpClient();
http.DefaultRequestHeaders.Add("X-API-Key", "YOUR_KEY");
var json = await http.GetStringAsync($"https://yourdomain.com/api/v1.php?url={Uri.EscapeDataString(fbUrl)}");
```

**POST JSON**
```bash
curl -X POST https://yourdomain.com/api/v1.php \
  -H "Content-Type: application/json" -H "X-API-Key: YOUR_KEY" \
  -d '{"url":"https://fb.watch/abc123/"}'
```

## Notes
- Only public videos work. Facebook changes its HTML often, so the regex patterns may need updates.
- Scraping Facebook may violate its Terms of Service; downloading copyrighted videos may be illegal. Use responsibly.
- Never commit real keys. `config.local.php` is git-ignored.

## 🤝 Contributing

Contributions are welcome! Anyone can help improve this project. Please read [CONTRIBUTING.md](CONTRIBUTING.md) for the full guide.

1. **Fork** the repository
2. Create a branch: `git checkout -b feature/your-feature`
3. Make your changes and test them
4. Commit: `git commit -m "Add: short description"`
5. Push: `git push origin feature/your-feature`
6. Open a **Pull Request**

Ways to help:
- 🐛 Report bugs or open an issue when Facebook changes its page structure and extraction breaks
- ✨ Suggest or add new features
- 🔧 Update the regex patterns in `parseHtmlForLinks()`
- 📚 Improve the docs or add client examples for more languages

Guidelines:
- Keep `api/v1.php` a single, dependency-free file
- Never commit real API keys or secrets
- Keep the JSON response format backward compatible

## 📄 License

This project is licensed under the [MIT License](LICENSE).

## 🧑‍💻 Credits

* Author: Saieed Rahman
* Company: SidMan Labs
* Support: [WhatsApp — Saieed Rahman](https://wa.me/97466489944)
