# The web interface

```bash
docker run -d --name dbsnag --restart unless-stopped -p 127.0.0.1:8080:8080 -v dbsnag:/data ghcr.io/abdullahrather/dbsnag-web
```

Open http://localhost:8080 and make your account. It is the only one: whoever opens the page first gets it, so do that right away.

1. **Add a database:** the real one, and an empty one for the copy, both MySQL or MariaDB or both PostgreSQL. Both addresses are tried before they are saved.
2. **Look for personal data**, and answer the questions about columns dbsnag can't judge.
3. **Make the copy.** You see at the end whether a real value is left in it. Later copies replace the earlier one, [as with `--replace`](use.md#the-same-copy-every-night).

Your answers can be downloaded as `dbsnag.json`, for the terminal or the [GitHub Action](action.md), and uploaded from there.

## Reaching your databases

The web interface runs in a container, so `localhost` is the container itself.

- **A database on the same computer:** the server is `host.docker.internal`. On Linux, add `--add-host host.docker.internal:host-gateway` to the command above.
- **A database in another container:** put both into the same Docker network, and use the container's name.

## What it keeps

Everything is in the volume `/data`: the account, the addresses, your answers and the history. The addresses with their passwords are encrypted with the key in `/data/key`. Back up both files together, and nobody else should be able to read them.

No value of your databases is kept, only names of tables and columns and the pattern of some values, such as `"Xxxxx 99"`.

## On a server

The command above only lets your own computer in. For others, put it behind a server that does HTTPS, such as Caddy or nginx, and add `-e TRUSTED_PROXIES=` with the address of that server. Don't open port 8080 to the internet.

## Updating

```bash
docker pull ghcr.io/abdullahrather/dbsnag-web
docker rm -f dbsnag
```

Then start it with the command at the top. What was running at that moment is shown as failed, and can be started again.
