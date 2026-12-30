# Plain PHP example

A page with the miner, the ticket, and a gateway, without a framework. Needs PHP 8.2 or later, 64 bits, and Composer.

## Try it

In an empty directory:

```sh
composer init --no-interaction --name=example/my-site --type=project --stability=dev
composer config repositories.php-monero vcs https://github.com/belisoful/php-monero
composer require belisoful/php-monero:dev-main
cp -R vendor/belisoful/php-monero/examples/plain-php/. .
cp -R vendor/belisoful/php-monero/js public/miner
php -r 'echo bin2hex(random_bytes(32));' > secret.txt
```

Then start the gateway and, in a second terminal, the site:

```sh
php gateway.php
```

```sh
php -S 127.0.0.1:8000 -t public
```

Open <http://127.0.0.1:8000> (not `localhost`, which is another site to a browser), press the button and agree. The browser's console shows each share.

**This is demonstration work: it is invented, and earns nothing.** The browser really computes it, so it uses the processor.

## Files

| File | |
|---|---|
| `config.php` | The settings of both sides |
| `public/index.php`, `public/support.js` | The page and its button |
| `public/ticket.php` | Gives the page a ticket, after the visitor agreed |
| `gateway.php` | The gateway's process |
| `gateway/Gateway.php`, `gateway/WebSocket.php` | Its loop and the connections to the browsers |
| `gateway/DemoPool.php` | The invented work |
| `gateway/StratumPool.php` | A connection to a real pool |

After an update of the package, copy `js` to `public/miner` again. Page and gateway must be of the same version.

## With a pool

`gateway/StratumPool.php` needs the package `belisoful/php-stratum`, which is **not published yet**. With it installed, name the pool and the login it asks for:

```sh
MINER_POOL=tcp://127.0.0.1:3333 MINER_LOGIN=my-login php gateway.php
```

It was tested with a pool written for the test, and not with a real one yet.

- All browsers share one connection, at most 255 at a time. The pool sees one miner.
- The pool sets the difficulty for the whole connection. A browser computes some tens of hashes a second, so at a difficulty of 10,000 it finds a share every few
  minutes. Ask for a low one, if the pool lets you.
- The login and the wallet address stay in the gateway. Never put them into a page.

## On a real site

- **Name everyone who receives the money** in `recipients`. The dialog shows them.
- **TLS.** Browsers accept only `wss://` from a page with `https://`. Let the web server do it and pass the connection on. For nginx:

  ```nginx
  server {
      listen 443 ssl;
      server_name gateway.example.com;
      # ssl_certificate and ssl_certificate_key
      location / {
          proxy_pass http://127.0.0.1:8080;
          proxy_http_version 1.1;
          proxy_set_header Upgrade $http_upgrade;
          proxy_set_header Connection "upgrade";
          proxy_read_timeout 90s;
      }
  }
  ```

- **Set** `site` to `https://example.com` and `gatewayUrl` to `wss://gateway.example.com/` in `config.php`.
- **Limit the tickets** one address gets in `public/ticket.php`, and the connections one address opens in the web server.
- **Keep the gateway running**, with systemd or the like. After a restart the browsers come back by themselves.
- `secret.txt` is as good as a password. Keep it out of the public directory and out of version control.
- Ask what the law where you and your visitors are requires for this, and what your host allows.
