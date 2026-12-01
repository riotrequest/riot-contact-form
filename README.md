# Riot Contact Form

**Simple contact forms for WordPress, with a private inbox built in.**

Start with a ready-to-edit contact form, place it with a shortcode, and choose where messages go. Save them in WordPress, email them to an address you choose, or do both. Each form has its own delivery settings.

**WordPress 6.2+** · **PHP 7.4+** · **GPL-2.0-or-later**

[Download RiotCF](https://github.com/riotrequest/riot-contact-form/releases/latest/download/riot-contact-form.zip) · [Release notes](https://github.com/riotrequest/riot-contact-form/releases/latest)

![RiotCF form editor showing customizable fields, a copyable shortcode, and per-form delivery settings](screenshots/form-editor.png)

## From install to first message

1. Download `riot-contact-form.zip` from the latest GitHub release.
2. In WordPress, go to **Plugins → Add New Plugin → Upload Plugin**, upload the ZIP, and activate **Riot Contact Form**.
3. Go to **RiotCF → Add Form**. Name it and edit the starter **Name**, **Email**, and **Message** fields. Add single-line text, paragraphs, email addresses, phone numbers, dropdowns, or checkboxes. Make fields required and reorder them in the editor.
4. Under **Submission delivery**, choose a mode, enter a recipient when email is enabled, and set the confirmation visitors see. Save the form.
5. Copy the generated shortcode and paste it into a **Shortcode** block on a page or post. Submit a test message, then check **RiotCF → Inbox**, the recipient mailbox, or both.

## Place a form

```text
[riotcf id="42"]
```

Use the ID from the shortcode shown in **RiotCF → Forms** or in the form editor. Each shortcode points to one form, so you can edit the fields or change delivery without replacing the shortcode.

## Where messages go

| Delivery setting | What happens when someone submits |
| --- | --- |
| **Save to Inbox** | The message appears under **RiotCF → Inbox** in WordPress. |
| **Send by email** | WordPress handles delivery to the form’s recipient. |
| **Save to Inbox and send by email** | RiotCF saves the message first, then attempts email delivery. The inbox keeps the message and shows the outcome of the email attempt. |

Filter the inbox by form, open a message to read the submitted fields, or permanently delete an individual message. Inbox access is restricted to users with permission to manage WordPress options.

![RiotCF Inbox showing the form filter, saved messages, and delivery statuses](screenshots/inbox.png)

RiotCF sends through the site’s WordPress mail configuration and uses the first submitted email address as the email’s **Reply-To**. **Email accepted** means WordPress accepted the send request. Final delivery depends on the site’s mail service and the recipient’s mail server.

## Spam protection

Every form has a hidden honeypot, expiring signed form tokens, rate limits, and duplicate-submission checks. The checks run on your WordPress site. Visitors get inline confirmation and field errors with JavaScript enabled. Standard form submissions also work with JavaScript disabled.

## Updates

RiotCF 1.0.2 adds GitHub updates to **Plugins** and **Dashboard → Updates**. Once installed, WordPress offers new stable releases while RiotCF is active. To let WordPress apply them automatically, select **Enable auto-updates** on the Plugins screen.

If you’re running RiotCF 1.0.1 or earlier, upload the latest release ZIP once under **Plugins → Add New Plugin → Upload Plugin** and select **Replace current with uploaded**. Your existing forms and inbox messages stay in the WordPress database.

Sites that manage plugins outside WordPress can disable GitHub version checks in `wp-config.php` and continue to install release ZIPs manually.

```php
define( 'RIOTCF_DISABLE_GITHUB_UPDATES', true );
```

## Publish a release

Update the plugin header and `RIOTCF_VERSION` in `riot-contact-form.php`, then update the stable tag and changelog in `readme.txt`. Commit on `main` before tagging. The release ZIP must be named `riot-contact-form.zip` and contain a top-level `riot-contact-form/` folder so WordPress can replace the installed plugin.

```bash
tag=v1.0.3
git tag -a "$tag" -m "Riot Contact Form ${tag#v}"
git archive --format=zip --prefix=riot-contact-form/ -o ../riot-contact-form.zip "$tag"
git push origin main "$tag"
gh release create "$tag" ../riot-contact-form.zip --verify-tag --latest \
  --title "Riot Contact Form ${tag#v}" --generate-notes
```

## License

Licensed under the GNU General Public License v2.0 or later. [License text](LICENSE) · [Shared Riot UI attribution](NOTICE)
