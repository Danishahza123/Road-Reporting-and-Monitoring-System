# Community repost update

Users can confirm an existing open issue instead of submitting another report.
The map shows the number of unique other users who reposted, their own repost
state, and the last confirmation time. One repost per account; repeated requests
do not increase the count. Users can undo only their own repost. Report owners
cannot repost their own issue. Resolved and rejected reports accept no new
reposts, but existing confirmations remain visible.

The report form suggests open reports within 50 metres after GPS/address
selection. Submission checks again on the server. Users compare descriptions
and photos and can explicitly submit a different defect nearby. Manual addresses
without coordinates cannot be checked by distance. This is a proximity suggestion,
not proof that two reports describe the same defect or that the user visited it.
Admins see counts and last confirmation dates and can order by most reposted.
Reposts do not automatically change severity or reopen closed reports.

## Existing InfinityFree installation

1. Back up your database and the files being replaced.
2. Before uploading PHP changes, import `reposts-update.sql` into the existing
   database using phpMyAdmin. It adds a table without replacing existing reports.
   With terminal access, use `php artisan migrate` instead of the SQL import.
3. Extract `website-reposts-update.zip` into `htdocs`, overwriting matching files.
   It includes controllers, model, API routes, the page template, JS/CSS, and the
   Laravel migration. Keep your hosted .env, vendor, and uploaded photos.
4. Clear existing route/view caches (terminal: `php artisan route:clear` and
   `php artisan view:clear`). If no terminal, remove only `bootstrap/cache/routes-*.php`
   cache files if present and compiled `.php` files inside `storage/framework/views`.
   Keep the directories, their access rules, and other bootstrap/cache files.
5. Refresh the website. Test with two accounts: one creates a GPS report; the
   other reposts it from the map. Check the count and admin sorting, repeat the
   click, undo it, and try submitting another report at the same coordinates.

The PHP dependencies and AI configuration are unchanged by this feature.
