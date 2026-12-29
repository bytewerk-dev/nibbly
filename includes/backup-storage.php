<?php
/** Explicit inventory and inbound transfers. Never create remote directories during a scan. */
function backupRemoteParse(string $name, ?string $scope): ?array {
    return $scope === null ? backupParseFilename($name) : editorialParseFilename($name);
}

function backupRemoteReceive(string $destination, string $url, array $options): void {
    $sink = @fopen($destination, 'wb');
    editorialCheck((bool)$sink);
    try {
        backupRemoteCurl($url, $options + ['sink'=>$sink]);
    } catch (Throwable $e) {
        @unlink($destination);
        throw $e;
    } finally { fclose($sink); }
}

function backupStorageXml(string $body, string $root): DOMXPath {
    $doc = new DOMDocument();
    editorialCheck(!str_contains($body, '<!DOCTYPE') && @$doc->loadXML($body, LIBXML_NONET)
        && !$doc->doctype && $doc->documentElement->localName === $root);
    return new DOMXPath($doc);
}

function backupStorageS3List(array $target, ?string $scope): array {
    $files = [];
    $cursor = '';
    $seen = [];
    do {
        [$url,$options,$prefix] = backupS3Request($target,$scope,'',null,$cursor);
        $xml = backupStorageXml(backupRemoteCurl($url,$options)['body'], 'ListBucketResult');
        foreach ($xml->query('/*/*[local-name()="Contents"]') as $entry) {
            $key = $xml->evaluate('string(*[local-name()="Key"])',$entry);
            if (!str_starts_with($key,$prefix)) continue;
            $name = substr($key,strlen($prefix));
            $parsed = backupRemoteParse($name,$scope);
            if ($parsed) $files[] = $parsed + ['file'=>$name,'size'=>(int)$xml->evaluate('string(*[local-name()="Size"])',$entry)];
        }
        $more = $xml->evaluate('string(/*/*[local-name()="IsTruncated"])');
        editorialCheck(in_array($more,['true','false'],true));
        if ($more === 'false') break;
        $cursor = $xml->evaluate('string(/*/*[local-name()="NextContinuationToken"])');
        editorialCheck($cursor !== '' && !isset($seen[$cursor]));
        $seen[$cursor] = true;
    } while (true);
    return $files;
}

function backupStorageDavList(array $target, ?string $scope): array {
    [$base,$headers] = backupRemoteDavLocation($target,$scope);
    $headers[] = 'Depth: 1';
    $headers[] = 'Content-Type: application/xml; charset=utf-8';
    $response = backupRemoteCurl($base.'/', [
        'method'=>'PROPFIND', 'headers'=>$headers,
        'body'=>'<propfind xmlns="DAV:"><prop><resourcetype/><getcontentlength/></prop></propfind>',
    ]);
    editorialCheck($response['status'] === 207);
    $xml = backupStorageXml($response['body'],'multistatus');
    $xml->registerNamespace('d','DAV:');
    $prefix = rawurldecode(parse_url($base,PHP_URL_PATH)).'/';
    $files = [];
    $entries = $xml->query('/d:multistatus/d:response');
    editorialCheck($entries->length > 0);
    foreach ($entries as $entry) {
        $path = rawurldecode((string)parse_url($xml->evaluate('string(d:href)',$entry),PHP_URL_PATH));
        if ($path === rtrim($prefix,'/') || $path === $prefix) {
            editorialCheck(!$xml->query('d:status[not(contains(.," 200"))]',$entry)->length);
            continue;
        }
        if (!str_starts_with($path,$prefix)) continue;
        $name = substr($path,strlen($prefix));
        $parsed = backupRemoteParse($name,$scope);
        if (!$parsed || $xml->query('.//d:collection',$entry)->length) continue;
        $props = $xml->query('d:propstat[contains(d:status," 200")]/d:prop',$entry);
        editorialCheck($props->length > 0);
        $files[] = $parsed + ['file'=>$name,'size'=>(int)$xml->evaluate('string(.//d:getcontentlength)',$entry)];
    }
    return $files;
}

function backupStorageSftp(array $target, ?string $scope, ?string $file = null, ?string $destination = null): array {
    [$conn,$sftp,$dir] = backupRemoteSftpConnection($target,$scope);
    editorialCheck((bool)$sftp);
    $path = @ssh2_sftp_realpath($sftp,$dir);
    editorialCheck($path && str_starts_with($path,'/'));
    $url = 'ssh2.sftp://' . (int)$sftp . $path;
    if ($file !== null) {
        $stat = @ssh2_sftp_lstat($sftp,$path.'/'.$file);
        editorialCheck($stat && ($stat['mode'] & 0170000) === 0100000 && $stat['size'] <= nibblyRestoreMaxBytes());
        $in = @fopen($url.'/'.$file,'rb');
        editorialCheck((bool)$in);
        try {
            $out = fopen($destination,'wb');
            try { editorialCheck(stream_copy_to_stream($in,$out,$stat['size']+1) === $stat['size']); }
            finally { fclose($out); }
        } finally { fclose($in); }
        return [];
    }
    $handle = @opendir($url);
    editorialCheck((bool)$handle);
    $files = [];
    try {
        while (($name = readdir($handle)) !== false) {
            $parsed = backupRemoteParse($name,$scope);
            if (!$parsed) continue;
            $stat = @ssh2_sftp_lstat($sftp,$path.'/'.$name);
            editorialCheck((bool)$stat);
            if (($stat['mode'] & 0170000) === 0100000) $files[] = $parsed + ['file'=>$name,'size'=>$stat['size']];
        }
    } finally { closedir($handle); }
    return $files;
}

function backupStorageList(array $target, ?string $scope): array {
    $files = match ($target['type']) {
        's3'=>backupStorageS3List($target,$scope),
        'webdav'=>backupStorageDavList($target,$scope),
        'sftp'=>backupStorageSftp($target,$scope),
    };
    return ['ok'=>true,'files'=>$files,'message'=>'OK'];
}

function backupStorageDownload(array $target, ?string $scope, string $file, string $destination): void {
    if ($target['type'] === 'sftp') {
        backupStorageSftp($target,$scope,$file,$destination);
        return;
    }
    if ($target['type'] === 's3') {
        [$url,$options] = backupS3Request($target,$scope,$file);
    } else {
        editorialCheck($target['type'] === 'webdav');
        [$base,$headers] = backupRemoteDavLocation($target,$scope);
        $url = $base.'/'.rawurlencode($file);
        $options = ['headers'=>$headers];
    }
    backupRemoteReceive($destination,$url,$options);
}

/** Prevent actions from an old dashboard tab targeting a different account or path. */
function backupStorageRevision(array $target): string {
    $settings = $target['settings'];
    $fields = backupRemoteProviders()[$target['type']]['secret_fields'];
    $identity = array_diff_key($settings,array_flip([...$fields,'expires_at','grant_id']));
    if (in_array($target['type'],['dropbox','google_drive','onedrive'],true)) $identity['grant'] = editorialGrant($settings);
    ksort($identity);
    return backupRevision([$target['id'],$target['type'],$identity,backupSiteIdentifier(),editorialFolder()]);
}

function backupStorageTarget(string $id, bool $editorial, ?string $revision = null): array {
    $targets = $editorial
        ? array_intersect_key(editorialDestinations(),array_flip(editorialConfig()['destinations']))
        : backupConfig()['remote_targets'];
    $matches = array_values(array_filter($targets,fn($t)=>$t['id'] === $id));
    editorialCheck(count($matches) === 1 && $matches[0]['enabled']);
    $target = $matches[0];
    if ($revision !== null) editorialCheck($revision === backupStorageRevision($target));
    $before = $target['settings'];
    backupRemoteRefreshTarget($target);
    if ($before !== $target['settings']) editorialCheck(backupSaveRemoteTarget($target));
    return $target;
}

function backupStorageInventory(array $target, bool $editorial): array {
    $result = backupRemoteList($target,$editorial);
    editorialCheck($result['ok']);
    $files = [];
    foreach ($result['files'] as $entry) {
        $parsed = backupRemoteParse($entry['file'],$editorial ? editorialFolder() : null);
        if (!$parsed) continue;
        $files[] = $parsed + ['profile'=>'full','file'=>$entry['file'],'size'=>$entry['size']];
    }
    return $files;
}

/** Validate a full archive without extracting or trusting its executable contents. */
function backupStorageCheckFull(ZipArchive $zip): void {
    editorialCheck(!backupHasEditorialMarker($zip));
    foreach (backupRestoreRequiredFiles() as $name) editorialCheck($zip->locateName($name) !== false);
    $page = false;
    $remaining = nibblyRestoreMaxBytes();
    for ($i=0; $i<$zip->numFiles; $i++) {
        $entry = $zip->statIndex($i);
        $name = $entry['name'];
        editorialCheck(NibblyProjectFiles::validPath(rtrim($name,'/')));
        if (str_ends_with($name,'/')) continue;
        if (preg_match('#^content/pages/[a-z]{2}_[a-z0-9_-]+\.json$#iD',$name)) $page = true;
        $remaining -= $entry['size'];
        editorialCheck($remaining >= 0);
        $stream = $zip->getStream($name);
        editorialCheck(is_resource($stream));
        $ctx = hash_init('crc32b');
        $bytes = hash_update_stream($ctx,$stream,$entry['size']+1);
        fclose($stream);
        editorialCheck($bytes === $entry['size'] && hash_final($ctx) === sprintf('%08x',$entry['crc']));
    }
    editorialCheck($page);
}

/** Caller holds the backup lock. Publish only a complete, verified ZIP, without replacing an existing copy. */
function backupStorageImport(array $target, bool $editorial, string $file): void {
    $parsed = backupRemoteParse($file,$editorial ? editorialFolder() : null);
    $dir = BACKUP_PATH . ($editorial ? 'editorial/' : '');
    $dest = $dir.$file;
    editorialCheck($parsed && !is_link(rtrim(BACKUP_PATH,'/')) && !is_link(rtrim($dir,'/'))
        && !file_exists($dest) && !is_link($dest));
    if (!is_dir($dir)) editorialCheck(mkdir($dir,0750,true));
    $matches = array_values(array_filter(backupStorageInventory($target,$editorial),fn($f)=>$f['file'] === $file));
    editorialCheck(count($matches) === 1);
    $size = $matches[0]['size'];
    editorialCheck($size >= 0 && $size <= nibblyRestoreMaxBytes());
    backupSpace($size);
    $tmp = $dir.'.restore-'.bin2hex(random_bytes(16)).'.part';
    try {
        editorialCheck(backupRemoteDownload($file,$target,$tmp,$editorial)['ok']);
        clearstatcache(true,$tmp);
        $bytes = filesize($tmp);
        editorialCheck($bytes > 0 && $bytes <= nibblyRestoreMaxBytes() && (!$size || $bytes === $size));
        $zip = new ZipArchive();
        editorialCheck($zip->open($tmp,ZipArchive::CHECKCONS) === true);
        try {
            if ($editorial) {
                $manifest = editorialReadManifest($zip,false);
                editorialCheck($manifest['include_media'] === $parsed['include_media']);
            } else backupStorageCheckFull($zip);
        } finally { $zip->close(); }
        if ($editorial) backupVerifyPayload($tmp,$manifest['files'],EDITORIAL_MANIFEST);
        editorialCheck(link($tmp,$dest));
    } finally { if (is_file($tmp)) @unlink($tmp); }
}

/** Recheck before a missing-only upload, even when the dashboard has an older snapshot. */
function backupStorageCheckMissing(string $id, bool $editorial, string $file, ?string $revision): void {
    $target = backupStorageTarget($id,$editorial,$revision);
    editorialCheck(!in_array($file,array_column(backupStorageInventory($target,$editorial),'file'),true));
}
