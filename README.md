# SuperBotMan

[![Latest Version on Packagist](https://img.shields.io/packagist/v/orchestratexr/super-botman.svg?style=flat-square)](https://packagist.org/packages/orchestratexr/super-botman)
[![License](https://img.shields.io/github/license/AccessVR/SuperBotMan)](https://github.com/AccessVR/SuperBotMan/blob/main/LICENSE.md)

A Laravel package that gives any host app a drop-in chat-widget UI plus a thin multi-channel adapter framework on top of the [Laravel AI SDK](https://github.com/laravel/ai).

SuperBotMan is the evolution of the prior `orchestratexr/botman-chat-sdk` package. The widget UI carried over; the LLM back-end (previously a hand-rolled BotMan + LLPhant integration) has been replaced by `laravel/ai`. See [`CHANGELOG.md`](CHANGELOG.md) for the full break-down — anything BotMan- or LLPhant-related is gone.

## What you get

- A bundled **Vue chat widget** (beacon + popup/docked iframe) that drops onto any Laravel page with one Blade directive.
- A **`Channel`** abstraction so the same agent code can serve the Web widget today, and Slack / Discord / your-transport-of-choice tomorrow, without the agents needing to know.
- An **`AgentRegistry`** so registering an agent and getting auto-mounted routes (POST endpoint, conversation list/show/delete) is three lines in your `AppServiceProvider`.
- A **CLI** (`php artisan super-botman:chat {slug}`) for testing a registered agent end-to-end without a browser, complete with `--continue` / `--conversation-id` / `--system` flags.

## What it isn't

- **Not an LLM framework.** Agents, tools, providers, structured output, streaming — all of that is `laravel/ai`'s job. SuperBotMan is the integration shell around it.
- **Not opinionated about persistence.** Conversation history lives in `laravel/ai`'s `agent_conversations` / `agent_conversation_messages` tables. SuperBotMan just exposes them through HTTP endpoints the widget understands.
- **Not a multi-tenant agent marketplace.** It's a tool for the host app's own developers to wire up agents. There's no UI for end-users to register their own.

## Installation

```bash
composer require orchestratexr/super-botman laravel/ai
```

Publish the package's config, views, and built JS/CSS assets, then run migrations:

```bash
php artisan vendor:publish --tag=super-botman-config
php artisan vendor:publish --tag=super-botman-views
php artisan vendor:publish --tag=super-botman-assets
php artisan vendor:publish --provider="Laravel\Ai\AiServiceProvider"
php artisan migrate
```

Add an Anthropic (or other Lab provider) key to your `.env`:

```bash
ANTHROPIC_API_KEY=sk-ant-...
```

## The 3-line host-app integration

Drop these in `AppServiceProvider::boot()`:

```php
use OrchestrateXR\SuperBotMan\Facades\SuperBotMan;
use OrchestrateXR\SuperBotMan\Channels\WebChannel;

SuperBotMan::registerAgent('chat', \App\Agents\ChatAgent::class)
    ->channel(WebChannel::class);
```

That auto-registers:

| Method | URL | Purpose |
|---|---|---|
| `POST` | `{mount}/chat` | Agent endpoint (the widget posts here) |
| `GET` | `{mount}/chat/conversations` | List the current user's conversations |
| `GET` | `{mount}/chat/conversations/{id}` | Fetch a conversation's messages (for resume) |
| `DELETE` | `{mount}/chat/conversations/{id}` | Delete a conversation |

`{mount}` defaults to `/chat` and is configurable in `config/super-botman.php`.

Drop the widget onto any Blade page:

```blade
@superbotman
```

Define your agent as a normal `laravel/ai` Agent class:

```php
namespace App\Agents;

use Laravel\Ai\Attributes\Provider;
use Laravel\Ai\Attributes\Model;
use Laravel\Ai\Concerns\RemembersConversations;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Promptable;

#[Provider(Lab::Anthropic)]
#[Model('claude-sonnet-4-5')]
class ChatAgent implements Agent, Conversational
{
    use Promptable, RemembersConversations;

    public function instructions(): string
    {
        return 'You are a helpful assistant.';
    }
}
```

## Customizing user identity

Most apps will want to override how SuperBotMan identifies the visitor — for naming the echo channel, for scoping conversation history, and for telling `laravel/ai` which user owns the conversation. Extend the default configurator and bind your subclass:

```php
namespace App\Services;

use OrchestrateXR\SuperBotMan\SuperBotManConfigurator;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;

class MyChat extends SuperBotManConfigurator
{
    public function agentUser(): Authenticatable
    {
        return Auth::user() ?? parent::agentUser();
    }

    public function isAnonymous(Authenticatable $user): bool
    {
        // E.g. for an app that authenticates everyone as a real user
        // and uses an `is_anonymous` flag for the shared visitor account:
        return $user->is_anonymous ?? parent::isAnonymous($user);
    }
}
```

```php
// AppServiceProvider::register()
$this->app->singleton(
    \OrchestrateXR\SuperBotMan\Contracts\SuperBotManConfigurator::class,
    fn ($app) => new \App\Services\MyChat($app),
);
```

An Eloquent user is handed to the SDK as itself, so its conversations are recorded under its morph class and its key, whatever the key column is called. A user that isn't a model is wrapped in a `ConversationParticipant` adapter that carries its auth identifier.

## Anonymous visitors

Two patterns are supported out of the box:

1. **Your app already authenticates every visitor as a real `User` row** (e.g. an "Anonymous User" account that unauthenticated sessions get). Override `agentUser()` to return `Auth::user()` and you're done. SuperBotMan never touches its own anonymous table.
2. **Your app has no anonymous-user concept.** The default configurator will get-or-create a row in `super_botman_anonymous_users` keyed by a session UUID and return that. When the visitor signs in, your app can run a "claim" step to reassign their conversations' `participant_type` and `participant_id` from the anonymous row to the real user (helper to follow).

SuperBotMan lists and guards conversations by their participant, so every visitor needs a real Authenticatable to own theirs; this design provides one.

## Multi-channel

The package ships only `WebChannel` today. To add Slack / Discord / etc., implement `OrchestrateXR\SuperBotMan\Contracts\Channel`:

```php
interface Channel
{
    public function inbound(Request $request): InboundMessage;
    public function outbound(AgentRunResult $result, ClientActionBag $actions, InboundMessage $inbound): Response;
    public function middleware(): array;            // ['web'], ['api', 'slack.signature'], ...
    public function endpoints(): array;             // [['POST', '/']], or multi-endpoint
    public function supportsConversationHistory(): bool;
}
```

Then register an agent with that channel:

```php
SuperBotMan::registerAgent('support', \App\Agents\SupportAgent::class)
    ->channel(\App\Channels\SlackChannel::class)
    ->middleware(['slack.signature']);
```

The same agent code runs over either transport.

## Configuration

`config/super-botman.php` (after publishing) covers the widget's appearance + the route mount prefix. The agent registry — *which agents exist, what URL they live at, what channel serves them* — is populated by your code calling `SuperBotMan::registerAgent(...)`, not by config.

## Theming

The widget ships light and dark looks, both driven by CSS custom properties (`--sbm-*`). Three config keys control them:

```php
// How the widget picks a theme:
//   'light' / 'dark' — pinned.
//   'class' — follow a dark class on the host page's <html>
//             (Tailwind's class convention; name set by themeDarkClass).
//             Re-themes live when a theme switcher toggles the class.
//   'media' — follow the visitor's OS preference, live.
'theme' => 'class',

// Override any palette token per theme. Tokens: page, surface,
// surface-soft, surface-strong, ink, ink-soft, ink-muted, edge,
// main (defaults to mainColor), on-main.
'palette' => [
    'light' => ['page' => '#f5f2ef'],
    'dark' => ['page' => '#16110e', 'surface' => '#2a221c'],
],
```

Hosts whose theme lives somewhere none of the modes can see can drive it directly: `window.superbotmanChatWidget.theme('dark')`. A `?theme=dark|light` query on the console URL pins that page at boot.

## Attachments

A visitor can attach one file to a message once you give the widget an attachments endpoint, either widget-wide or on a single page (a page's setting wins):

```php
'attachments' => ['endpoint' => '/chat-attachments'],
```

The widget never stores the file itself. It uploads before the message is sent, through three routes your app provides:

- `POST {endpoint}` with `{fileName, size}` returns `{id, name, upload: {url, method, headers}}`. The widget sends the file's bytes to `upload.url` (a presigned storage URL, typically) with exactly those headers.
- `POST {endpoint}/{id}/finish` is called once the bytes are sent, and returns the status below.
- `GET {endpoint}/{id}` returns `{id, name, state, ready, failed}`. The widget polls it every two seconds.

Send stays disabled until `ready` is true, so you decide what "ready" means: a file the agent can already read, or one that has merely arrived. The message then carries only the id, and your configurator's `describeAttachment(string $attachmentId, Authenticatable $user): ?array` turns it into something the agent can use. Whatever it returns reaches `renderUserPrompt()` as the context's `attachment` entry; return null for an id the user may not reference.

A client of your own can send several files with one message by posting `attachmentIds[]` alongside (or instead of) `attachmentId`. Every description then arrives in the context's `attachments` list, in order, and the first is still `attachment`.

## Testing

```bash
composer test
```

## Contributing

See [CONTRIBUTING](CONTRIBUTING.md).

## Security

If you discover any security related issues, please email acollegeman@gmail.com instead of using the issue tracker.

## Credits

- [Aaron Collegeman](https://github.com/collegeman)
- [All Contributors](../../contributors)

## License

The MIT License (MIT). See [LICENSE](LICENSE.md).

## About OrchestrateXR

[OrchestrateXR](https://orchestratexr.com) is the easiest way to create and deploy XR content. Use your web browser to create for mobile, tablets, PCs and XR devices.
