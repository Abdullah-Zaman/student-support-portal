<?php

namespace App\Support\Mailbox;

use ZipArchive;

/**
 * Decides whether a mailbox attachment may be downloaded or sent. It looks
 * at the file name (every extension in it), the real content type read from
 * the bytes, macros inside Office files and the contents of archives. It
 * never opens or runs anything: archives are only listed.
 */
class AttachmentGuard
{
    /**
     * Extensions that can run code, script a browser or mount as a disk.
     * Macro-enabled Office formats are included.
     */
    private const BLOCKED_EXTENSIONS = [
        'exe', 'dll', 'com', 'scr', 'pif', 'msi', 'msp', 'bat', 'cmd', 'vbs', 'vbe', 'js', 'jse', 'mjs', 'wsf', 'wsh', 'ps1', 'psm1', 'jar', 'reg', 'cpl', 'gadget',
        'html', 'htm', 'xhtml', 'shtml', 'svg', 'svgz', 'hta', 'xml', 'xsl', 'lnk', 'url', 'scf', 'iso', 'img', 'vhd', 'vhdx', 'dmg', 'apk', 'appx', 'msix', 'app', 'sh', 'bin', 'ws', 'inf', 'chm',
        'msc', 'jnlp', 'library-ms', 'search-ms', 'settingcontent-ms', 'appref-ms', 'diagcab', 'xbap', 'vb', 'ocx', 'sys', 'py', 'pyw', 'pl', 'php', 'ps1xml',
        'docm', 'dotm', 'xlsm', 'xltm', 'xlam', 'xlsb', 'pptm', 'potm', 'ppam', 'ppsm', 'sldm', 'xll', 'wll', 'one', 'swf',
    ];

    /**
     * Archives the portal does not hand out for download (they can be sent
     * and are still listed, with a link to open them in Gmail).
     */
    private const DOWNLOAD_BLOCKED_ARCHIVES = ['rar', '7z', 'tar'];

    /**
     * Extensions that make an archive nested when found inside a zip.
     */
    private const NESTED_ARCHIVES = ['zip', 'rar', '7z', 'tar', 'gz', 'tgz', 'bz2', 'xz', 'jar'];

    /**
     * Real content types that are refused whatever the file is called.
     */
    private const BLOCKED_MIME_PREFIXES = [
        'text/html', 'application/xhtml', 'image/svg', 'application/javascript', 'text/javascript', 'application/x-javascript',
        'application/x-dosexec', 'application/x-msdownload', 'application/x-executable', 'application/x-mach-binary', 'application/x-sharedlib',
        'application/x-iso9660-image', 'application/x-ms-shortcut', 'application/hta', 'application/java-archive', 'application/vnd.ms-cab-compressed',
    ];

    /**
     * Extensions whose real type must match, so a renamed file is caught.
     */
    private const TYPE_CHECKED = [
        'pdf' => ['application/pdf'],
        'png' => ['image/png'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'gif' => ['image/gif'],
    ];

    /**
     * Why the attachment must be refused from its name alone, or null.
     */
    public function nameProblem(string $name): ?string
    {
        $withoutStream = explode(':', $name, 2)[0];
        $segments = explode('.', strtolower(rtrim(trim($withoutStream), " .\t\r\n\0")));
        array_shift($segments);

        foreach ($segments as $segment) {
            if (in_array(trim($segment), self::BLOCKED_EXTENSIONS, true)) {
                return __('This file type is blocked for safety.');
            }
        }

        return null;
    }

    /**
     * Why a listed attachment must not be offered for download, judged
     * from its name and declared size alone.
     */
    public function listingProblem(string $name, int $size): ?string
    {
        if ($size > $this->maxBytes()) {
            return __('This file is too big.');
        }

        return $this->downloadNameProblem($name);
    }

    /**
     * The name check for downloads: the sending checks plus archive types
     * the portal cannot look inside.
     */
    public function downloadNameProblem(string $name): ?string
    {
        $reason = $this->nameProblem($name);

        if ($reason !== null) {
            return $reason;
        }

        if (in_array(strtolower(pathinfo(explode(':', $name, 2)[0], PATHINFO_EXTENSION)), self::DOWNLOAD_BLOCKED_ARCHIVES, true)) {
            return __('Archives like this cannot be downloaded here.');
        }

        return null;
    }

    /**
     * Why the attachment must be refused, or null when it is fine.
     */
    public function problem(string $name, string $bytes, bool $forDownload = false): ?string
    {
        $reason = $forDownload ? $this->downloadNameProblem($name) : $this->nameProblem($name);

        if ($reason !== null) {
            return $reason;
        }

        if (strlen($bytes) > $this->maxBytes()) {
            return __('This file is too big.');
        }

        $mime = $this->realMime($bytes);

        foreach (self::BLOCKED_MIME_PREFIXES as $prefix) {
            if (str_starts_with($mime, $prefix)) {
                return __('This file type is blocked for safety.');
            }
        }

        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        if (isset(self::TYPE_CHECKED[$extension]) && ! in_array($mime, self::TYPE_CHECKED[$extension], true)) {
            return __('The file content does not match its type.');
        }

        if ($this->hasOleMacros($bytes)) {
            return __('Files with macros are blocked for safety.');
        }

        if (str_starts_with($bytes, "PK\x03\x04") || $extension === 'zip') {
            return $this->archiveProblem($bytes, $forDownload);
        }

        return null;
    }

    public function maxBytes(): int
    {
        return (int) config('mailbox.attachments.max_kb') * 1024;
    }

    private function realMime(string $bytes): string
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);

        return is_string($mime) ? strtolower($mime) : 'application/octet-stream';
    }

    /**
     * Old Office files (OLE2) keep macros in a VBA storage.
     */
    private function hasOleMacros(string $bytes): bool
    {
        if (! str_starts_with($bytes, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1")) {
            return false;
        }

        return str_contains($bytes, '_VBA_PROJECT') || str_contains($bytes, "_\0V\0B\0A\0_\0P\0R\0O\0J\0E\0C\0T\0") || str_contains($bytes, "M\0a\0c\0r\0o\0s\0");
    }

    /**
     * Lists a zip without extracting it: too many entries, a huge unpacked
     * size, a macro project or a blocked file inside all refuse the zip.
     */
    private function archiveProblem(string $bytes, bool $forDownload): ?string
    {
        $path = tempnam(sys_get_temp_dir(), 'mbx');

        if ($path === false) {
            return __('This file could not be checked.');
        }

        try {
            file_put_contents($path, $bytes);

            $zip = new ZipArchive;

            if ($zip->open($path, ZipArchive::RDONLY) !== true) {
                return __('This archive could not be checked.');
            }

            if ($zip->numFiles > (int) config('mailbox.attachments.max_archive_entries')) {
                $zip->close();

                return __('This archive has too many files.');
            }

            $unpacked = 0;

            for ($index = 0; $index < $zip->numFiles; $index++) {
                $stat = $zip->statIndex($index);

                if ($stat === false) {
                    continue;
                }

                $entry = (string) $stat['name'];
                $unpacked += (int) $stat['size'];

                if ($forDownload && ($stat['encryption_method'] > 0 || in_array(strtolower(pathinfo($entry, PATHINFO_EXTENSION)), self::NESTED_ARCHIVES, true))) {
                    $zip->close();

                    return __('Encrypted or nested archives cannot be downloaded here.');
                }

                if (str_contains(strtolower($entry), 'vbaproject.bin') || $this->nameProblem(basename($entry)) !== null) {
                    $zip->close();

                    return __('This archive holds a blocked file.');
                }
            }

            $zip->close();

            if ($unpacked > (int) config('mailbox.attachments.max_unpacked_kb') * 1024) {
                return __('This archive is too big when unpacked.');
            }

            return null;
        } finally {
            @unlink($path);
        }
    }
}
