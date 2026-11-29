<?php

namespace App\Support\Contacts;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Streams a contact CSV. Nothing here loads the whole file into a string.
 */
class ContactCsvFile
{
    public const MAX_DATA_ROWS = 10000;

    /** @var list<string> */
    public const COLUMNS = ['name', 'email', 'phone', 'company', 'tags'];

    private const BOM = "\xEF\xBB\xBF";

    /** @var resource */
    private $handle;

    private int $rowNumber = 1;

    private bool $closed = false;

    /**
     * @param  resource  $handle
     * @param  array<string, int>  $columns
     */
    private function __construct($handle, private array $columns)
    {
        $this->handle = $handle;
    }

    /**
     * Copy the upload onto the tenant's local disk, without a UTF-8 BOM.
     * The disk root is already this tenant's directory while tenancy is initialized.
     */
    public static function store(UploadedFile $file): string
    {
        $relative = 'imports/'.Str::random(40).'.csv';
        $directory = Storage::disk('local')->path('imports');

        if (! is_dir($directory) && ! mkdir($directory, 0755, true) && ! is_dir($directory)) {
            throw new InvalidContactCsv('The file must be UTF-8 text.');
        }

        $in = fopen($file->getRealPath(), 'rb');
        $out = fopen(Storage::disk('local')->path($relative), 'wb');

        if ($in === false || $out === false) {
            if (is_resource($in)) {
                fclose($in);
            }

            if (is_resource($out)) {
                fclose($out);
            }

            throw new InvalidContactCsv('The file must be UTF-8 text.');
        }

        // The filesystem adapter rewinds a stream passed to writeStream,
        // which would put a stripped BOM back. Copy straight to the
        // tenant file instead.
        try {
            self::stripBom($in);

            if (stream_copy_to_stream($in, $out) === false) {
                throw new InvalidContactCsv('The file must be UTF-8 text.');
            }
        } finally {
            fclose($in);
            fclose($out);
        }

        return $relative;
    }

    public static function isUtf8Text(string $path): bool
    {
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            return false;
        }

        $pending = '';

        while (! feof($handle)) {
            $chunk = fread($handle, 8192);

            if ($chunk === false) {
                fclose($handle);

                return false;
            }

            if ($chunk === '') {
                break;
            }

            if (str_contains($chunk, "\0")) {
                fclose($handle);

                return false;
            }

            [$complete, $pending] = self::splitTrailingPartial($pending.$chunk);

            if ($complete !== '' && ! mb_check_encoding($complete, 'UTF-8')) {
                fclose($handle);

                return false;
            }
        }

        fclose($handle);

        return $pending === '';
    }

    public static function open(string $path): self
    {
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            throw new InvalidContactCsv('The CSV must start with a header row.');
        }

        self::stripBom($handle);
        $header = self::read($handle);

        if ($header === false || self::isBlank($header)) {
            fclose($handle);

            throw new InvalidContactCsv('The CSV must start with a header row.');
        }

        $columns = self::mapHeader($header);

        if (! isset($columns['name'])) {
            fclose($handle);

            throw new InvalidContactCsv('The CSV must have a name column in the header row.');
        }

        return new self($handle, $columns);
    }

    /**
     * Data rows after the header. Blank lines are not counted.
     * Stops once the file is past the import limit.
     */
    public function dataRowCount(): int
    {
        $count = 0;

        while (($row = self::read($this->handle)) !== false) {
            if (self::isBlank($row)) {
                continue;
            }

            $count++;

            if ($count > self::MAX_DATA_ROWS) {
                return $count;
            }
        }

        return $count;
    }

    /**
     * @param  callable(int, array<int, string|null>, bool): void  $callback
     */
    public function eachDataRow(callable $callback): void
    {
        while (($row = self::read($this->handle)) !== false) {
            $this->rowNumber++;
            $callback($this->rowNumber, $row, self::isBlank($row));
        }
    }

    /**
     * The cells as they appeared in the file, for columns this import understands.
     *
     * @param  array<int, string|null>  $row
     * @return array<string, string>
     */
    public function values(array $row): array
    {
        $values = [];

        foreach ($this->columns as $field => $index) {
            $cell = $row[$index] ?? null;
            $values[$field] = $cell === null ? '' : (string) $cell;
        }

        return $values;
    }

    public function close(): void
    {
        if ($this->closed) {
            return;
        }

        $this->closed = true;

        if (is_resource($this->handle)) {
            fclose($this->handle);
        }
    }

    public function __destruct()
    {
        $this->close();
    }

    /**
     * @param  array<int, string|null>  $row
     */
    public static function isBlank(array $row): bool
    {
        foreach ($row as $cell) {
            if ($cell !== null && trim((string) $cell) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  resource  $handle
     */
    private static function stripBom($handle): void
    {
        $prefix = fread($handle, 3);

        if ($prefix === false || $prefix === '' || $prefix === self::BOM) {
            return;
        }

        fseek($handle, -strlen($prefix), SEEK_CUR);
    }

    /**
     * @param  resource  $handle
     * @return array<int, string|null>|false
     */
    private static function read($handle): array|false
    {
        $row = fgetcsv($handle, null, ',', '"', '');

        return $row === false ? false : $row;
    }

    /**
     * @param  array<int, string|null>  $header
     * @return array<string, int>
     */
    private static function mapHeader(array $header): array
    {
        $map = [];

        foreach ($header as $index => $name) {
            if ($name === null) {
                continue;
            }

            $key = strtolower(trim((string) $name, " \t\n\r\0\x0B\u{FEFF}"));

            if (! in_array($key, self::COLUMNS, true) || isset($map[$key])) {
                continue;
            }

            $map[$key] = $index;
        }

        return $map;
    }

    /**
     * A multibyte character can sit on a chunk boundary. Hold those bytes
     * for the next chunk instead of calling the text invalid.
     *
     * @return array{0: string, 1: string}
     */
    private static function splitTrailingPartial(string $data): array
    {
        $length = strlen($data);

        if ($length === 0) {
            return ['', ''];
        }

        $index = $length - 1;
        $continuations = 0;

        while ($index >= 0 && $continuations < 3 && (ord($data[$index]) & 0xC0) === 0x80) {
            $index--;
            $continuations++;
        }

        if ($index < 0) {
            return ['', $data];
        }

        $lead = ord($data[$index]);
        $expected = 1;

        if ($lead >= 0xC2 && $lead <= 0xDF) {
            $expected = 2;
        } elseif ($lead >= 0xE0 && $lead <= 0xEF) {
            $expected = 3;
        } elseif ($lead >= 0xF0 && $lead <= 0xF4) {
            $expected = 4;
        } elseif ($lead >= 0x80) {
            return [$data, ''];
        }

        if (($length - $index) < $expected) {
            return [substr($data, 0, $index), substr($data, $index)];
        }

        return [$data, ''];
    }
}
