<?php
declare(strict_types=1);

namespace Core\Modules;

use RuntimeException;

/** Stores optional, validated SVG icons and self-contained GLB models for stable item IDs. */
final class ItemAssetManagementService
{
    private const MAX_SVG_BYTES = 1048576;
    private const MAX_GLB_BYTES = 104857600;

    public function __construct(private string $projectRoot, private ContentManagementService $content)
    {
        $this->projectRoot = rtrim($this->projectRoot, '/');
    }

    public function upload(string $itemId, string $kind, array $file): array
    {
        $this->assertIdentity($itemId, $kind);
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new RuntimeException($this->uploadError((int)($file['error'] ?? UPLOAD_ERR_NO_FILE)));
        $tmp = $file['tmp_name'] ?? '';
        if (!is_string($tmp) || !is_file($tmp) || !is_uploaded_file($tmp)) throw new RuntimeException('The uploaded asset could not be verified as an HTTP upload.');
        $bytes = filesize($tmp);
        $limit = $kind === 'icon' ? self::MAX_SVG_BYTES : self::MAX_GLB_BYTES;
        if (!is_int($bytes) || $bytes < 1 || $bytes > $limit) throw new RuntimeException('Asset size must be between 1 byte and ' . ($kind === 'icon' ? '1 MB' : '100 MiB') . '.');
        $data = file_get_contents($tmp);
        if (!is_string($data)) throw new RuntimeException('Could not read the uploaded asset.');
        $safe = $kind === 'icon' ? $this->validateSvg($data) : $this->validateGlb($data);
        $extension = $kind === 'icon' ? 'svg' : 'glb';
        $relative = 'items/' . $itemId . '/' . $kind . '-' . substr(hash('sha256', $safe), 0, 20) . '-' . bin2hex(random_bytes(4)) . '.' . $extension;
        $target = $this->projectRoot . '/storage/assets/' . $relative;
        $directory = dirname($target);
        if (!is_dir($directory) && !@mkdir($directory, 0770, true) && !is_dir($directory)) throw new RuntimeException('Could not create the item asset storage directory.');
        if (file_put_contents($target, $safe, LOCK_EX) === false) throw new RuntimeException('Could not store the validated item asset.');

        try {
            $documents = $this->content->documents();
            if (!isset($documents['items']['entries'][$itemId])) throw new RuntimeException('The requested item does not exist in Content Management.');
            $entry = $documents['items']['entries'][$itemId];
            $field = $kind === 'icon' ? 'icon_asset' : 'model_asset';
            $previousRelative = is_string($entry[$field] ?? null) ? $entry[$field] : null;
            $entry[$field] = $relative;
            $documents['items']['entries'][$itemId] = $entry;
            $saved = $this->content->save('items', (int)$documents['items']['revision'], $documents['items']);
            if ($previousRelative !== null && $previousRelative !== $relative) { try { $oldPath=$this->resolveStoredPath($previousRelative,$itemId,$kind); if(is_file($oldPath)) @unlink($oldPath); } catch (\Throwable) {} }
        } catch (\Throwable $e) {
            @unlink($target);
            throw $e;
        }
        return ['item_id' => $itemId, 'kind' => $kind, 'asset' => $relative, 'revision' => $saved['revision'], 'size' => strlen($safe), 'sha256' => hash('sha256', $safe)];
    }

    public function remove(string $itemId, string $kind): array
    {
        $this->assertIdentity($itemId, $kind);
        $documents = $this->content->documents();
        if (!isset($documents['items']['entries'][$itemId])) throw new RuntimeException('The requested item does not exist in Content Management.');
        $field = $kind === 'icon' ? 'icon_asset' : 'model_asset';
        $relative = $documents['items']['entries'][$itemId][$field] ?? null;
        if (!is_string($relative) || $relative === '') return ['item_id' => $itemId, 'kind' => $kind, 'removed' => false];
        unset($documents['items']['entries'][$itemId][$field]);
        $saved = $this->content->save('items', (int)$documents['items']['revision'], $documents['items']);
        $path = $this->resolveStoredPath($relative, $itemId, $kind);
        if (is_file($path)) @unlink($path);
        return ['item_id' => $itemId, 'kind' => $kind, 'removed' => true, 'revision' => $saved['revision']];
    }

    public function read(string $itemId, string $kind, bool $allowDisabled = false): array
    {
        $this->assertIdentity($itemId, $kind);
        $documents = $this->content->documents();
        $item = $documents['items']['entries'][$itemId] ?? null;
        if (!is_array($item)) throw new RuntimeException('The requested item does not exist.');
        if (($item['enabled'] ?? true) === false && !$allowDisabled) throw new RuntimeException('Assets for disabled items are not available to the client.');
        $field = $kind === 'icon' ? 'icon_asset' : 'model_asset';
        $relative = $item[$field] ?? null;
        if (!is_string($relative) || $relative === '') throw new RuntimeException('This item has no ' . ($kind === 'icon' ? 'SVG icon' : 'GLB model') . '.');
        $path = $this->resolveStoredPath($relative, $itemId, $kind);
        if (!is_file($path)) throw new RuntimeException('The item asset is missing from storage.');
        $body = file_get_contents($path);
        if (!is_string($body)) throw new RuntimeException('Could not read the item asset.');
        return ['body' => $body, 'content_type' => $kind === 'icon' ? 'image/svg+xml; charset=utf-8' : 'model/gltf-binary'];
    }

    private function assertIdentity(string $itemId, string $kind): void
    {
        if (!preg_match('/^[a-z][a-z0-9_]{1,63}$/', $itemId)) throw new RuntimeException('Invalid stable item ID.');
        if (!in_array($kind, ['icon', 'model'], true)) throw new RuntimeException('Asset type must be icon or model.');
    }

    private function resolveStoredPath(string $relative, string $itemId, string $kind): string
    {
        $prefix = 'items/' . $itemId . '/' . $kind . '-';
        $extension = $kind === 'icon' ? '.svg' : '.glb';
        if (!str_starts_with($relative, $prefix) || !str_ends_with($relative, $extension) || str_contains($relative, '..') || str_contains($relative, '\\')) throw new RuntimeException('Stored asset reference is invalid.');
        return $this->projectRoot . '/storage/assets/' . $relative;
    }

    /** Conservative allow-list sanitizer; external references, scripts, text and embedded raster are rejected. */
    private function validateSvg(string $svg): string
    {
        if (str_contains($svg, "\0") || preg_match('/<!DOCTYPE|<!ENTITY|<\s*(script|foreignObject|image|iframe|object|embed|audio|video|style|text|use)\b/i', $svg)) throw new RuntimeException('SVG contains a prohibited element or declaration.');
        $svg = preg_replace('/<\?xml[^?]*\?>/i', '', $svg) ?? $svg;
        $svg = preg_replace('/<!--[\s\S]*?-->/', '', $svg) ?? $svg;
        if (strlen($svg) > self::MAX_SVG_BYTES || !preg_match('/^\s*<svg\b/i', $svg)) throw new RuntimeException('Upload must be a standalone SVG document with an svg root element.');
        if (preg_match('/&(?!(amp|lt|gt|quot|apos|#\d+|#x[0-9a-f]+);)/i', $svg)) throw new RuntimeException('SVG contains an unsupported entity reference.');
        $allowedTags = ['svg','g','defs','path','polygon','polyline','rect','circle','ellipse','line','linearGradient','radialGradient','stop','clipPath','mask'];
        $allowedAttrs = ['xmlns','width','height','viewBox','preserveAspectRatio','version','id','d','points','fill','fill-rule','fill-opacity','stroke','stroke-width','stroke-linecap','stroke-linejoin','stroke-miterlimit','stroke-dasharray','stroke-dashoffset','stroke-opacity','opacity','transform','x','y','x1','y1','x2','y2','cx','cy','r','rx','ry','offset','stop-color','stop-opacity','gradientUnits','gradientTransform','clipPathUnits','maskUnits','maskContentUnits','clip-path','mask'];
        preg_match_all('/<[^>]+>/s', $svg, $matches);
        $tags = $matches[0] ?? [];
        if ($tags === []) throw new RuntimeException('SVG contains no vector elements.');
        $stack = []; $rootCount = 0;
        foreach ($tags as $index => $tag) {
            if (preg_match('/^<\s*\?/', $tag) || preg_match('/^<\s*!/', $tag)) continue;
            if (!preg_match('/^<\s*(\/?)\s*([A-Za-z][A-Za-z0-9]*)\b([\s\S]*?)(\/?)>$/', $tag, $m)) throw new RuntimeException('SVG contains malformed markup.');
            $closing = $m[1] === '/'; $name = $m[2]; $tail = $m[3]; $self = $m[4] === '/';
            if (!in_array($name, $allowedTags, true)) throw new RuntimeException('SVG element is not allowed: ' . $name . '.');
            if ($closing) { if ($stack === [] || array_pop($stack) !== $name) throw new RuntimeException('SVG elements are not properly nested.'); continue; }
            if ($stack === []) { $rootCount++; if ($name !== 'svg') throw new RuntimeException('SVG root element must be svg.'); }
            preg_match_all('/([A-Za-z_:][A-Za-z0-9_.:-]*)\s*=\s*("[^"]*"|\'[^\']*\')/', $tail, $attrs, PREG_SET_ORDER);
            $consumed = preg_replace('/([A-Za-z_:][A-Za-z0-9_.:-]*)\s*=\s*("[^"]*"|\'[^\']*\')/', '', $tail) ?? $tail;
            if (trim(str_replace('/', '', $consumed)) !== '') throw new RuntimeException('SVG contains malformed or unsupported attributes.');
            foreach ($attrs as $attr) {
                $attrName = $attr[1]; $value = substr($attr[2], 1, -1);
                if (!in_array($attrName, $allowedAttrs, true)) throw new RuntimeException('SVG attribute is not allowed: ' . $attrName . '.');
                if ($attrName !== 'xmlns' && preg_match('/url\((?!\s*#[A-Za-z_][A-Za-z0-9_.:-]*\s*\))|javascript:|data:|https?:|\/\//i', $value)) throw new RuntimeException('SVG external or embedded resource references are not allowed.');
                if (in_array($attrName, ['clip-path','mask','fill','stroke'], true) && str_contains($value, 'url(') && !preg_match('/^url\(#[A-Za-z_][A-Za-z0-9_.:-]*\)$/', $value)) throw new RuntimeException('SVG paint references must point to an internal definition.');
                if ($attrName === 'xmlns' && $value !== 'http://www.w3.org/2000/svg') throw new RuntimeException('SVG namespace is invalid.');
            }
            if (!$self) $stack[] = $name;
        }
        if ($rootCount !== 1 || $stack !== []) throw new RuntimeException('SVG document is incomplete or has multiple roots.');
        if (!preg_match('/<svg\b[^>]*\bxmlns\s*=\s*(["\'])http:\/\/www\.w3\.org\/2000\/svg\1/i', $svg)) throw new RuntimeException('SVG must declare the standard SVG namespace.');
        $outside = preg_replace('/<[^>]+>/s', '', $svg) ?? $svg;
        if (trim($outside) !== '') throw new RuntimeException('SVG text nodes are not permitted; provide vector shapes only.');
        return trim($svg) . "\n";
    }

    private function validateGlb(string $glb): string
    {
        if (strlen($glb) < 20 || substr($glb, 0, 4) !== 'glTF') throw new RuntimeException('Upload is not a valid binary glTF (GLB) file.');
        $header = unpack('Vversion/Vlength', substr($glb, 4, 8));
        if (($header['version'] ?? 0) !== 2 || ($header['length'] ?? 0) !== strlen($glb)) throw new RuntimeException('GLB header version or declared file length is invalid.');
        $offset = 12; $json = null; $binLength = 0; $chunkIndex = 0;
        while ($offset + 8 <= strlen($glb)) {
            $chunk = unpack('Vlength/Vtype', substr($glb, $offset, 8)); $offset += 8;
            $length = (int)$chunk['length']; $type = (int)$chunk['type'];
            if ($length < 0 || $offset + $length > strlen($glb)) throw new RuntimeException('GLB contains an invalid chunk length.');
            $payload = substr($glb, $offset, $length); $offset += $length;
            if ($chunkIndex === 0 && $type === 0x4E4F534A) $json = json_decode(rtrim($payload, " \t\r\n\0"), true);
            elseif ($type === 0x004E4942) $binLength = $length;
            else throw new RuntimeException('GLB contains an unsupported or out-of-order chunk.');
            $chunkIndex++;
        }
        if ($offset !== strlen($glb) || !is_array($json) || ($json['asset']['version'] ?? '') !== '2.0') throw new RuntimeException('GLB JSON chunk or glTF 2.0 asset declaration is invalid.');
        foreach (['buffers','images'] as $group) foreach (($json[$group] ?? []) as $resource) {
            if (isset($resource['uri'])) {
                $uri = (string)$resource['uri'];
                if (!str_starts_with($uri, 'data:')) throw new RuntimeException('GLB must be self-contained; external resource URIs are not allowed.');
            }
        }
        foreach (($json['buffers'] ?? []) as $buffer) if ((int)($buffer['byteLength'] ?? 0) > $binLength && !isset($buffer['uri'])) throw new RuntimeException('GLB binary buffer is shorter than its declared byteLength.');
        return $glb;
    }

    private function uploadError(int $code): string
    {
        return match ($code) { UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Uploaded asset exceeds the server upload size limit.', UPLOAD_ERR_PARTIAL => 'Asset upload was incomplete.', UPLOAD_ERR_NO_FILE => 'Choose an SVG or GLB file first.', UPLOAD_ERR_NO_TMP_DIR => 'Server upload temporary directory is unavailable.', UPLOAD_ERR_CANT_WRITE => 'Server could not write the uploaded asset.', UPLOAD_ERR_EXTENSION => 'A server extension stopped the asset upload.', default => 'Asset upload failed.' };
    }
}
