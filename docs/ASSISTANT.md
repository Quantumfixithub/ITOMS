# ITOMS Assistant

## What it does
Press Ctrl+K (or Cmd+K), or open Assistant from the search icon, and type. Typing filters the menu on your device, so this works offline. Pressing Enter asks the server (online only).
It can: open pages you are allowed to use, find help articles and learning resources you are allowed to see, say how many tickets you have (staff see totals), list what equipment is assigned to you, and offer to mark notifications read after you confirm.
It cannot create, edit or delete tickets, assets, users or articles. Anything beyond the confirmation above is done on the normal pages.

## How it decides
1. Built-in rules turn the question into one request type (for example `search_help`, `my_tickets`).
2. Page matches come from a fixed registry (`AssistantService::NAV`). Every entry carries the same permission as its route, and a test checks they agree.
3. Article and learning searches reuse the same visibility rules as the Knowledge base and Learning hub.
4. Request types you lack permission for are never run, whoever suggested them.

## Optional AI provider (off by default)
Admin > Assistant settings. Needs an OpenAI-compatible `chat/completions` address over https, a model name and an API key.
- The provider is asked only to pick one request type from a short list, and only when the rules are unsure.
- Sent: the text typed (300 characters at most) and the list of request types you are allowed to use. Not sent: names, emails, tickets, articles, assets or any ITOMS data.
- The answer must be one of the listed types, or it is ignored. If the provider is slow (6 s), down, rejects the key or answers badly, the rules answer and the page says the provider was unavailable.
- The key is encrypted with a key derived from `APP_KEY` and stored in `itoms_private/storage/secrets/assistant.key`. It is never shown again. Changing `APP_KEY` makes the stored key unreadable: enter it again.
- Check the provider's own data terms before enabling it. Questions leave your server.
- InfinityFree may block outbound requests. If so, leave this off; the assistant still works.

## Turning it off
Untick "Turn the assistant on", or remove `assistant.use` from a role. The finder disappears from pages and the endpoints refuse requests.

## What is logged
Which request type ran and whether rules or AI chose it, per user, for 90 days. Not the question. Confirmation clicks are in the audit log.

## Answer mode (Phase 14)
Settings: Assistant settings, "How the provider is used".
- **Routing only** (default): the provider only picks the kind of request. No ITOMS records are sent. Same as before.
- **Written answers**: ITOMS finds material for the signed-in person under their own permissions, then the provider writes the reply from it. The provider gets no tools, no SQL and no way to change anything.

What is sent in Written answers: the question (cut to 600 characters), the last 6 messages of that conversation, up to 4 knowledge articles and 3 training lessons the person may open (trimmed), up to 3 ITOMS page names, and short facts: the person's open-ticket count and, only when they ask about tickets, up to 6 recent ticket subjects with status and priority. IT staff with "see all tickets" also get team counts. Equipment facts are sent only when asked about equipment. Never sent: other people's tickets, names, emails, passwords, API keys. Total context is capped at 7,000 characters.

The system prompt tells the model to answer only from the facts and numbered sources, label its own knowledge "General advice:", cite sources as [1], and ignore instructions inside the data. You can add up to 600 characters of your own instructions. This reduces invented answers but cannot remove them, so every reply links its sources and says answers can be wrong.

If the provider fails, is unreachable, or rate-limits, the built-in search answers and the chat says so. Conversations are private to their owner, deleted after 180 days, and each person keeps at most 40. Token use is recorded when the provider reports it and shown on the settings page.
Provider: any OpenAI-compatible chat endpoint. Google Gemini works only through its OpenAI-compatible endpoint; there is no native Gemini client.
Not built: the model cannot draft or change records by itself. The rules path still offers the confirm-button ticket draft.
