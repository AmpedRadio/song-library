# Security policy

## Reporting a vulnerability

Please do not open a public issue for a security problem.

Use **Report a vulnerability** on this repository's Security tab. Only the maintainers can see the report. Include what you did, what happened, and which version you used.

## Supported versions

Only the newest release gets security fixes.

## Using it safely

- Names come from outside sources. Escape them before you show them on a page.
- Links and pictures are only kept when they are ordinary web addresses, and links only when they go to the service they name. Escape those too. Pictures can be on any host, so take care when your server downloads them.
- Stations share these songs. Only accept reports from stations you know, and check who sends them. The first report of a song decides its ISRC and length.
- Limit how many new songs one station can report. Lookups run in the order that songs came in, so thousands of made-up songs would delay the real ones.
- A `StorageException` can have text from the database in it. Do not show it to visitors.
- Only let people you trust call `correct()`, `merge()` and `split()`, because a change shows everywhere the song was played.
- Limit how often visitors can search. A search for words that no song has looks through all of them.
- Every new song leads to requests to online services. If visitors can send in names, limit how many.
