# LinkedIn Authentication Guide

This scraper now supports **automatic cookie generation** using your LinkedIn credentials!

## Quick Start

1. **Edit `backend/.env` file** with your LinkedIn credentials:
```bash
LINKEDIN_EMAIL=your-email@example.com
LINKEDIN_PASSWORD=your-password
```

2. **Restart Docker containers:**
```bash
docker-compose restart app
```

3. **Test the API:**
```bash
curl -X POST http://localhost:8080/api/scrape \
  -H "Content-Type: application/json" \
  -d '{"profile_url": "https://www.linkedin.com/in/williamhgates/"}'
```

That's it! The system will automatically login, get cookies, cache them, and start scraping.

---

## Two Authentication Methods

### Method 1: Automatic (Recommended) ✨

Set credentials in `backend/.env`:
```env
LINKEDIN_EMAIL=your-email@example.com
LINKEDIN_PASSWORD=your-password
```

**Features:**
- ✅ Automatic login and cookie generation
- ✅ Cookie caching (24 hours)
- ✅ Auto-refresh when expired
- ✅ Cookie validation before use

### Method 2: Manual Cookies (Legacy)

Get cookies from browser and set in `backend/.env`:
```env
LINKEDIN_LI_AT=AQEDAT6gCaYBEs9k...
LINKEDIN_JSESSIONID=ajax:4959746642948524145
```

---

## Testing Authentication

Test your credentials before using the API:

```bash
docker exec -it linkedin-profile-scrape-app-1 php test_auth.php your-email@example.com your-password
```

Output shows if authentication works and displays the generated cookies.

---

## How It Works

1. **First request** → Authenticate with LinkedIn using credentials
2. **Get cookies** → Extract `li_at` and `JSESSIONID` from response
3. **Cache cookies** → Store in `/tmp/linkedin_cookies.json` (24h TTL)
4. **Subsequent requests** → Use cached cookies (no re-authentication)
5. **Cookie expires** → Automatically re-authenticate

---

## Troubleshooting

### ❌ "Authentication failed: Could not retrieve li_at cookie"
- Wrong email/password
- LinkedIn blocked the login attempt
- Try logging in manually first via browser

### ❌ "LinkedIn requires additional verification (2FA/CAPTCHA)"
- Disable 2FA on the account
- Login manually in browser first
- Use manual cookies as fallback

### ❌ "No valid cookies and no credentials provided"
- Set either credentials OR cookies in `.env`

### ⚠️ Empty profile data returned
- Cookies may be invalid (even if auth succeeded)
- LinkedIn may be blocking/rate-limiting
- Try a different profile URL
- Check `/tmp/*.json` files in container for raw responses

---

## Security Notes

⚠️ **Important:**
- Never commit `.env` to Git
- Use a dedicated LinkedIn account (not personal)
- This violates LinkedIn's ToS - use at own risk
- LinkedIn may ban accounts doing this

---

## Advanced Usage

### Get profile contact info:
```bash
# Requires being connected to the profile
curl http://localhost:8080/api/contact-info?username=billg
```

### Get network stats:
```bash
curl http://localhost:8080/api/network-info?username=billg
```

### Clear cookie cache:
```bash
docker exec linkedin-profile-scrape-app-1 rm /tmp/linkedin_cookies.json
```

---

## Rate Limiting Best Practices

- Add 2-5 second delays between requests
- Don't scrape 100+ profiles in rapid succession  
- Monitor for "challenge" responses from LinkedIn
- Rotate accounts if doing bulk scraping

For full documentation, see the source code comments in:
- `backend/src/LinkedInAuth.php`
- `backend/src/CookieCache.php`
- `backend/src/LinkedInScraper.php`
