<?php

declare(strict_types=1);

namespace Semitexa\WebApps\Application\Service;

use Semitexa\Core\Attribute\InjectAsReadonly;
use Semitexa\Os\Application\Service\OpenDialogStore;
use Semitexa\Os\Application\Service\OsConsoleAccess;
use Semitexa\WebApps\Application\Payload\Request\WebAppLaunchPayload;
use Semitexa\Core\Tool\AsTool;
use Semitexa\Core\Tool\ToolConfirmation;
use Semitexa\Core\Tool\ToolInterface;
use Semitexa\Core\Tool\ToolCall;
use Semitexa\Core\Tool\ToolResult;

/**
 * Open (and remember) any external website as an OS app. The model resolves the
 * service the user names into a short title + its canonical URL; this registers
 * it in {@see WebAppStore} and opens it as a dialog window wrapping the site
 * ({@see \Semitexa\WebApps\Application\Handler\PayloadHandler\WebAppLaunchHandler}),
 * where the user logs in and uses it. Registered apps persist and relaunch from
 * the "Your apps" launcher.
 *
 * This is the generic replacement for bespoke per-service dialogs (YouTube,
 * music, …): the model finds the site, we wrap it, the OS remembers it.
 */
#[AsTool(
    name: 'open-web-app',
    summary: 'Open (and remember) an external website or service as an OS app.',
    useWhen: 'The user wants to open, add, or use any external website / online service — YouTube, Netflix, Gmail, Google Docs, Spotify, Twitch, a bank, any site ("open YouTube", "add Netflix", "put on some music", "відкрий гугл документи"). Put a short display name in `name` and the service\'s canonical https URL in `url` (e.g. "https://www.youtube.com", "https://docs.google.com").',
    avoidWhen: 'The user wants a built-in OS tool (calendar, tic-tac-toe) or a plain answer — not an external website.',
    destructive: false,
    confirmation: ToolConfirmation::Never,
    exposeArguments: ['name', 'url'],
    argumentHints: [
        'name' => 'Short display name (e.g. "YouTube").',
        'url' => 'Canonical https URL (e.g. "https://www.youtube.com").',
    ],
    surfaces: ['web'],
)]
final class OpenWebAppSkill implements ToolInterface
{
    /**
     * The container's, which reads the site the request is for: built here
     * with `new`, its settings store had no tenant context, and every site
     * read and wrote the root site's list.
     */
    #[InjectAsReadonly]
    protected WebAppStore $store;

    /** The container's too: built with `new`, the window was saved to the root site's list. */
    #[InjectAsReadonly]
    protected OpenDialogStore $dialogs;

    /** Who may open the window this adds: an editor's site was added to the site's list and its window refused. */
    #[InjectAsReadonly]
    protected OsConsoleAccess $access;

    public function call(array $arguments, ToolCall $call): ToolResult
    {
        return ToolResult::text($this->invoke($arguments));
    }

    /** @param array<string, mixed> $arguments */
    public function invoke(array $arguments): string
    {
        if (isset($this->access) && !$this->access->opens(WebAppLaunchPayload::class)) {
            return 'Web apps are added by the site\'s admins: ask one to add it.';
        }

        $name = trim((string) ($arguments['name'] ?? ''));
        $url = trim((string) ($arguments['url'] ?? ''));

        if ($url === '') {
            return $name !== ''
                ? 'What\'s the web address for "' . $name . '"?'
                : 'Which site should I open? Tell me the name and I\'ll open it.';
        }
        if ($name === '') {
            $name = (string) (parse_url(str_contains($url, '://') ? $url : 'https://' . $url, PHP_URL_HOST) ?: 'App');
        }

        try {
            $app = $this->store->add($name, $url);
        } catch (\InvalidArgumentException $e) {
            return 'I couldn\'t open that: ' . $e->getMessage();
        }

        // Open it as a dialog wrapping the site. The client reveals the window
        // once it sees the new dialog (reveal-after-executed in the shell).
        $this->dialogs->open(
            skill: 'webapp:' . $app['id'],
            title: $app['name'],
            icon: $app['icon'],
            entry: '/os/webapp/' . rawurlencode($app['id']),
        );

        return 'Opened ' . $app['name'] . ' — log in and use it right here. I\'ll keep it in your apps.';
    }
}
