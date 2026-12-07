# Under Control

**A safe space for your mind.** A small web app for moments when things feel like too much: an AI check-in chat, a journal, notes to your future self, panic help and a breathing exercise.

> Under Control is a self-help tool, not a therapist or a medical service. If you or someone near you is in danger, contact your local emergency services.

*(The repository is named `CMS`; the app is called Under Control.)*

<img src="assets/login.png" alt="The Under Control login screen: a soft peach gradient, the app name, the tagline 'A safe space for your mind', email and password fields, and Log in and Create account buttons." width="49%"> <img src="assets/app.png" alt="The main screen: a greeting card reading 'Stay soft with yourself', tabs for Chat, Journal, Message to self, Panic help and Breathing, and the chat box open." width="49%">

## What's inside

| Tab | What it does |
|---|---|
| **Chat** | A calm check-in with an AI companion that listens, reflects and suggests small coping steps |
| **Journal** | Write, edit and delete entries |
| **Message to self** | Leave yourself notes and get a reminder badge |
| **Panic help** | A short grounding routine, plus space to save your own method |
| **Breathing** | A guided breathing exercise you can start and stop |

**The chat companion** runs on OpenAI's `gpt-4o-mini`. Its instructions say it is not a licensed therapist, keep replies to two to four warm sentences, ask one gentle question at a time, and never diagnose or give medical advice. If someone mentions self-harm or immediate danger, it expresses concern, encourages contacting emergency services and a trusted person, and offers to help find crisis resources. If the AI request fails, the chat falls back to simple keyword-based replies.

## How it works

```mermaid
flowchart LR
    B["Browser<br/>index.html"] -->|"sign up · log in · reset"| SA["Supabase Auth"]
    B -->|"usage events"| SE[("Supabase<br/>events table")]
    B -->|"chat message + history"| PHP["api/chat.php"] -->|"gpt-4o-mini"| OAI["OpenAI API"]
    B -.->|"journal, notes, panic method"| LS["Browser localStorage"]
```

It's a single page of HTML, CSS and JavaScript. Journal entries, notes to self and your saved panic method are stored in the browser's `localStorage`. Sign-in and usage events go to Supabase straight from the page. Only the chat needs a server, because the OpenAI key must stay off the client.

## Run it locally

You need PHP 8 and an OpenAI API key.

```bash
export OPENAI_API_KEY="your-key"        # or copy config.example.php to config.php and fill it in
php -S localhost:8000
```

Open <http://localhost:8000>.

`index.html` points at a Supabase project through `SUPABASE_URL` and `SUPABASE_ANON_KEY`. To use your own, replace both and create an `events` table with `user_id`, `event`, `payload` and `created_at` columns. `schema.sql` shows that shape in MySQL. Access to your data is then governed by your project's row-level security policies.

## Before you deploy

- **The chat endpoint is open.** `api/chat.php` allows any origin and has no login check or rate limit, so anyone who finds a public deployment can spend your OpenAI key. Add authentication and rate limiting first.
- **TLS verification.** If no CA bundle is found, `chat.php` falls back to skipping certificate verification. That is fine for local development, not for production.
- **Privacy.** Chat messages are sent to OpenAI. Usage events (such as which tools were opened) are written to Supabase, and some of them, like account creation and failed logins, include the email address. Say so in any privacy notice, and think hard before shipping this to real users in a mental-health setting.

## Repository map

| Path | What it is |
|---|---|
| `index.html` | The whole app |
| `api/chat.php` | Chat proxy to OpenAI. The only server code the page calls |
| `config.example.php` | Template for the API key. `config.php` is git-ignored |
| `CHANGELOG_AI_CHAT.md` | Notes from adding the AI chat |
| `login.php`, `signup.php`, `track.php`, `db.php`, `schema.sql` | An earlier PHP and MySQL backend. `index.html` doesn't call it |
| `api/login.js`, `api/signup.js`, `api/track.js` | Node serverless versions, using Supabase and bcrypt. Not called by the page either |
