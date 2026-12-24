---
description: Set the host, the port or the socket of the MySQL, MariaDB or PostgreSQL server in local.xml.
---

# Database connection

The installer writes the database connection to `app/etc/local.xml`. The `<host>` node takes the
same values as the **Host** field of the installer and the `--db_host` option of `./maho install`.

```xml
<global>
    <resources>
        <default_setup>
            <connection>
                <host>127.0.0.1:3307</host>
                <username>maho</username>
                <password>secret</password>
                <dbname>maho</dbname>
                <engine>mysql</engine>
                <active>1</active>
            </connection>
        </default_setup>
    </resources>
</global>
```

| Value of `<host>` | Example |
|---|---|
| Host name or IP address | `db.example.com` |
| Host and port | `127.0.0.1:3307` |
| IPv6 address | `::1` |
| IPv6 address and port, with brackets | `[::1]:3307` |
| Socket file (MySQL and MariaDB) | `/var/run/mysqld/mysqld.sock` |
| Socket directory (PostgreSQL) | `/var/run/postgresql` |

- The port can also be in a separate node: `<port>3307</port>`. If `<host>` also has a port, Maho
  uses the port in `<host>`.
- Without a port, Maho uses the default port: 3306 for MySQL and MariaDB, 5432 for PostgreSQL. For
  PostgreSQL, the `PGPORT` environment variable changes this default.
- <span class="version-badge">v27.1+</span> PostgreSQL accepts a port in `<host>`. Before this
  version, use `<port>`.
- The `db:connect`, `db:query`, `db:export` and `db:import` commands read the same values.
  <span class="version-badge">v27.1+</span> Before this version, `db:connect` and `db:query` on MySQL
  and MariaDB accept no port and no socket.

!!! warning "MySQL and MariaDB: `localhost` ignores the port"
    PHP and the MySQL client connect to `localhost` through the default socket, and ignore the
    port. To use a different port on the same server, write `127.0.0.1:3307`.
