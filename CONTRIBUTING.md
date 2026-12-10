# Contributing

Thanks for helping make SEO free for everyone!

## Principles

1. **Light:** no front-end assets, no build step, no new dependencies without discussion.
2. **Cache-friendly:** anything expensive must be cached through `PaksoftSEO\Cache` and invalidated through `Purger`.
3. **Secure:** escape on output, sanitize on input, nonce and capability checks on every action.
4. **Standards:** WordPress Coding Standards (`composer phpcs`) and PHP 7.4 compatibility.

## Workflow

1. Fork, then create a branch: `feat/short-name` or `fix/short-name`.
2. Run `composer lint && composer phpcs`.
3. Open a PR describing *what* and *why*, with screenshots for UI changes.

## Reporting bugs

Please include your WordPress, PHP and web-server versions, which object cache and CDN you use, and the steps to reproduce. For security issues, please use GitHub's private vulnerability reporting instead of a public issue.
