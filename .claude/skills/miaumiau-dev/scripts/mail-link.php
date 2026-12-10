<?php

// Runs in the web container, where Mailpit listens on port 8025. Called by mail-link.sh.
$to = $argv[1] ?? null;
$list = json_decode((string) file_get_contents('http://127.0.0.1:8025/api/v1/messages?limit=50'), true);
foreach ($list['messages'] ?? [] as $summary) {
    $recipients = array_column($summary['To'] ?? [], 'Address');
    if (null !== $to && !in_array(strtolower($to), array_map('strtolower', $recipients), true)) {
        continue;
    }
    $mail = json_decode((string) file_get_contents('http://127.0.0.1:8025/api/v1/message/'.$summary['ID']), true);
    preg_match('#https?://\S+#', $mail['Text'] ?? '', $link);
    echo $mail['Subject'], "\n", implode(', ', $recipients), "\n", $link[0] ?? '(no link)', "\n";
    exit(0);
}
fwrite(STDERR, "No mail found.\n");
exit(1);
