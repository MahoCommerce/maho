<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

namespace Maho\Io;

use FTP\Connection;

class Ftp extends \Maho\Io
{
    public const int ERROR_EMPTY_HOST = 1;
    public const int ERROR_INVALID_CONNECTION = 2;
    public const int ERROR_INVALID_LOGIN = 3;
    public const int ERROR_INVALID_PATH = 4;
    public const int ERROR_INVALID_MODE = 5;
    public const int ERROR_INVALID_DESTINATION = 6;
    public const int ERROR_INVALID_SOURCE = 7;

    /**
     * Connection config
     *
     * @var array<string, mixed>
     */
    protected ?array $_config = null;

    /**
     * An FTP connection
     *
     * @var Connection|false
     */
    protected Connection|false|null $_conn = null;

    /**
     * Error code
     */
    protected ?int $_error = null;

    protected string|false|null $_tmpFilename = null;

    /**
     * Open a connection
     *
     * Possible argument keys:
     * - host        required
     * - port        default 21
     * - timeout     default 90
     * - user        default anonymous
     * - password    default empty
     * - ssl         default false
     * - passive     default false
     * - path        default empty
     * - file_mode   default FTP_BINARY
     *
     * @param array<string, string|int|bool|null> $args
     */
    #[\Override]
    public function open(array $args = []): bool
    {
        if (empty($args['host'])) {
            $this->_error = self::ERROR_EMPTY_HOST;
            throw new Exception('Empty host specified');
        }

        if (empty($args['port'])) {
            $args['port'] = 21;
        }

        if (empty($args['user'])) {
            $args['user'] = 'anonymous';
            $args['password'] = 'anonymous@noserver.com';
        }

        if (empty($args['password'])) {
            $args['password'] = '';
        }

        if (empty($args['timeout'])) {
            $args['timeout'] = 90;
        }

        if (empty($args['file_mode'])) {
            $args['file_mode'] = FTP_BINARY;
        }

        $this->_config = $args;

        if (empty($this->_config['ssl'])) {
            $this->_conn = @ftp_connect($this->_config['host'], $this->_config['port'], $this->_config['timeout']);
        } else {
            $this->_conn = @ftp_ssl_connect($this->_config['host'], $this->_config['port'], $this->_config['timeout']);
        }
        if (!$this->_conn) {
            $this->_error = self::ERROR_INVALID_CONNECTION;
            throw new Exception('Could not establish FTP connection, invalid host or port');
        }

        if (!@ftp_login($this->_conn, $this->_config['user'], $this->_config['password'])) {
            $this->_error = self::ERROR_INVALID_LOGIN;
            $this->close();
            throw new Exception('Invalid user name or password');
        }

        if (!empty($this->_config['path'])) {
            if (!@ftp_chdir($this->_conn, $this->_config['path'])) {
                $this->_error = self::ERROR_INVALID_PATH;
                $this->close();
                throw new Exception('Invalid path');
            }
        }

        if (!empty($this->_config['passive'])) {
            if (!@ftp_pasv($this->_conn, true)) {
                $this->_error = self::ERROR_INVALID_MODE;
                $this->close();
                throw new Exception('Invalid file transfer mode');
            }
        }

        return true;
    }

    /**
     * Close a connection
     */
    #[\Override]
    public function close(): void
    {
        @ftp_close($this->_conn);
    }

    /**
     * Create a directory. The method ignores $mode and $recursive.
     *
     * @return string|false The name of the new directory
     */
    #[\Override]
    public function mkdir(string $dir, int $mode = 0777, bool $recursive = true): string|false
    {
        return @ftp_mkdir($this->_conn, $dir);
    }

    /**
     * Delete a directory
     */
    #[\Override]
    public function rmdir(string $dir, bool $recursive = false): bool
    {
        return @ftp_rmdir($this->_conn, $dir);
    }

    /**
     * Get current working directory
     */
    #[\Override]
    public function pwd(): string|false
    {
        return @ftp_pwd($this->_conn);
    }

    /**
     * Change current working directory
     */
    #[\Override]
    public function cd(string $dir): bool
    {
        return @ftp_chdir($this->_conn, $dir);
    }

    /**
     * Read a file to result, file or stream
     *
     * @param string|resource|null $dest destination file name, stream, or if null will return file contents
     */
    #[\Override]
    public function read(string $filename, mixed $dest = null): string|bool
    {
        if (is_string($dest)) {
            $result = ftp_get($this->_conn, $dest, $filename, $this->_getFileMode());
        } else {
            if (is_resource($dest)) {
                $stream = $dest;
            } elseif (is_null($dest)) {
                $stream = tmpfile();
            } else {
                $this->_error = self::ERROR_INVALID_DESTINATION;
                return false;
            }

            $result = ftp_fget($this->_conn, $stream, $filename, $this->_getFileMode());

            if (is_null($dest)) {
                if ($result) {
                    fseek($stream, 0);
                    $result = '';
                    while (($s = fread($stream, 4096)) !== false && $s !== '') {
                        $result .= $s;
                    }
                }
                fclose($stream);
            }
        }
        return $result;
    }

    /**
     * Write a file from string, file or stream
     *
     * @param string|resource $src filename, string data or source stream
     */
    #[\Override]
    public function write(string $filename, mixed $src, ?int $mode = null): bool
    {
        if (is_string($src) && is_readable($src)) {
            return @ftp_put($this->_conn, $filename, $src, $this->_getFileMode());
        }
        if (is_string($src)) {
            $stream = tmpfile();
            fputs($stream, $src);
            fseek($stream, 0);
        } elseif (is_resource($src)) {
            $stream = $src;
        } else {
            $this->_error = self::ERROR_INVALID_SOURCE;
            return false;
        }
        $result = ftp_fput($this->_conn, $filename, $stream, $this->_getFileMode());
        if (is_string($src)) {
            fclose($stream);
        }
        return $result;
    }

    /**
     * Delete a file
     */
    #[\Override]
    public function rm(string $filename): bool
    {
        return @ftp_delete($this->_conn, $filename);
    }

    /**
     * Rename or move a directory or a file
     */
    #[\Override]
    public function mv(string $src, string $dest): bool
    {
        return @ftp_rename($this->_conn, $src, $dest);
    }

    /**
     * Change mode of a directory or a file
     *
     * @return int|false The new mode
     */
    #[\Override]
    public function chmod(string $filename, int $mode): int|false
    {
        return @ftp_chmod($this->_conn, $mode, $filename);
    }

    /**
     * @return list<array{text: string, id: string}>
     */
    #[\Override]
    public function ls(?string $grep = null): array
    {
        $ls = @ftp_nlist($this->_conn, '.');

        $list = [];
        foreach ($ls as $file) {
            $list[] = [
                'text' => $file,
                'id' => $this->pwd() . '/' . $file,
            ];
        }

        return $list;
    }

    protected function _tmpFilename(bool $new = false): string|false
    {
        if ($new || !$this->_tmpFilename) {
            $this->_tmpFilename = tempnam(md5(uniqid((string) random_int(0, mt_getrandmax()), true)), '');
        }
        return $this->_tmpFilename;
    }

    /**
     * @return 1|2
     */
    protected function _getFileMode(): int
    {
        return (int) $this->_config['file_mode'] === FTP_ASCII ? FTP_ASCII : FTP_BINARY;
    }
}
