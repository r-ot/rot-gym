<?php
declare(strict_types=1);

date_default_timezone_set('Europe/Vienna');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        throw new InvalidArgumentException('POST required.');
    }

    $files = [
        'reinsi' => __DIR__ . '/../data/trainings.json',
    ];

    $user = $_SERVER['REMOTE_USER'] ?? '';

    if (!isset($files[$user])) {
        http_response_code(403);
        throw new InvalidArgumentException('Access denied.');
    }

    // Only accept JSON requests from our own frontend.
    if (
        ($_SERVER['HTTP_X_GYM_REQUEST'] ?? '') !== '1' ||
        strpos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0 ||
        (
            isset($_SERVER['HTTP_ORIGIN']) &&
            $_SERVER['HTTP_ORIGIN'] !== 'https://' . ($_SERVER['HTTP_HOST'] ?? '')
        )
    ) {
        http_response_code(403);
        throw new InvalidArgumentException('Invalid request origin.');
    }



    //der POST wird nciht von php aus ner form befüllt sondern liegt 
    //bereits als roher json string im HTTP Request body!
    //file_get_contents('php://input' liest den body und wir speichern ihn als raw
    /**
     * in unserem beispiel: $raw = file_get_contents('php://input', false, null, 0, 100001);
     * 
     * file_get_contents(
     *     $filename,
     *     $use_include_path,
     *     $context,
     *     $offset,
     *     $length
     * );
     */
    $raw = file_get_contents('php://input', false, null, 0, 100001);

    if ($raw === false || strlen($raw) > 100000) {
        throw new InvalidArgumentException('Invalid request body.');
    }

    $input = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

    if (!is_array($input)) {
        throw new InvalidArgumentException('Invalid JSON payload.');
    }

    $types = [
        'hard_a'     => ['A', 'hard', 'Hard A'],
        'hard_b'     => ['B', 'hard', 'Hard B'],
        'moderate_a' => ['A', 'moderate', 'Mod A'],
        'moderate_b' => ['B', 'moderate', 'Mod B'],
        'lower'      => ['Lower', 'lower', 'Legs / Lower'],
    ];

    $date = $input['date'] ?? null;
    $type = $input['type'] ?? null;

    $dateObject = is_string($date)
        ? DateTimeImmutable::createFromFormat('!Y-m-d', $date)
        : false;

    if (
        !$dateObject ||
        $dateObject->format('Y-m-d') !== $date ||
        !is_string($type) ||
        !isset($types[$type]) ||
        !isset($input['exercises']) ||
        !is_array($input['exercises']) ||
        count($input['exercises']) < 1 ||
        count($input['exercises']) > 50
    ) {
        throw new InvalidArgumentException('Invalid date, type or exercises.');
    }

    $title = $input['title'] ?? '';

    if (!is_string($title) || strlen($title) > 160) {
        throw new InvalidArgumentException('Invalid title.');
    }

    $title = trim($title);

    if ($title === '') {
        $title = $types[$type][2] . ($type === 'lower' ? '' : ' NEO7');
    }

    $file = $files[$user];

    // Separate lock file keeps concurrent saves serialized.
    $lock = fopen(dirname($file) . '/.save-workout.lock', 'c');

    if (!$lock || !flock($lock, LOCK_EX)) {
        throw new RuntimeException('Could not lock training data.');
    }

    $temp = null;

    try {
        // Always reload the latest version while holding the lock.
        $data = json_decode(
            (string) file_get_contents($file),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $catalog = array_column($data['exercises'], null, 'id');

        $entries = [];
        $setCount = 0;
        $weightedSets = 0;

        foreach ($input['exercises'] as $i => $exercise) {
            $id = $exercise['exercise_id'] ?? null;
            $sets = $exercise['sets'] ?? null;

            if (
                !is_string($id) ||
                !isset($catalog[$id]) ||
                !is_array($sets) ||
                count($sets) < 1 ||
                count($sets) > 30
            ) {
                throw new InvalidArgumentException('Invalid exercise or sets.');
            }

            $cleanSets = [];

            foreach ($sets as $j => $set) {
                $kind = $set['set_type'] ?? null;
                $kg = $set['weight_kg'] ?? null;
                $reps = $set['reps'] ?? null;
                $rir = $set['rir'] ?? '';

                if (
                    !in_array($kind, ['working', 'warmup', 'backoff'], true) ||
                    (
                        $kg !== null &&
                        (
                            (!is_int($kg) && !is_float($kg)) ||
                            !is_finite((float) $kg) ||
                            $kg < 0 ||
                            $kg > 2000
                        )
                    ) ||
                    !is_int($reps) ||
                    $reps < 1 ||
                    $reps > 500 ||
                    !is_string($rir)
                ) {
                    throw new InvalidArgumentException('Invalid set values.');
                }

                $clean = [
                    'order' => $j + 1,
                    'set_type' => $kind,
                    'weight_kg' => $kg,
                    'reps' => $reps,
                ];

                if ($kg !== null) {
                    $clean['load_basis'] =
                        $catalog[$id]['equipment'] === 'dumbbell'
                            ? 'per_dumbbell'
                            : 'reported_machine_or_barbell_kg';

                    $weightedSets++;
                }

                $rir = trim($rir);

                if ($rir !== '') {
                    if (!preg_match('/^(\d{1,2})(?:\s*[-–]\s*(\d{1,2}))?$/u', $rir, $m)) {
                        throw new InvalidArgumentException('RIR must be 2 or 1-2.');
                    }

                    $min = (int) $m[1];
                    $max = isset($m[2]) ? (int) $m[2] : $min;

                    if ($min > $max || $max > 10) {
                        throw new InvalidArgumentException('Invalid RIR range.');
                    }

                    $clean['rir_min'] = $min;
                    $clean['rir_max'] = $max;
                }

                $cleanSets[] = $clean;
                $setCount++;
            }

            $entries[] = [
                'exercise_id' => $id,
                'order' => $i + 1,
                'sets' => $cleanSets,
            ];
        }

        // Generate a unique session ID for this date/split.
        $prefix = $date . '-' . strtolower($types[$type][0]) . '-';
        $ids = array_column($data['sessions'], 'id');
        $n = 1;

        do {
            $sessionId = $prefix . sprintf('%02d', $n++);
        } while (in_array($sessionId, $ids, true));

        $new_session = [
            'id' => $sessionId,
            'date' => $date,
            'source_posted_date' => date('Y-m-d'),
            'title' => $title,
            'day' => $types[$type][0],
            'intensity' => $types[$type][1],
            'program' => stripos($title, 'NEO7') !== false ? 'NEO7' : null,
            'exercises' => $entries,
        ];

        $data['sessions'][] = $new_session;

        // Update the existing dashboard statistics.
        $data['period']['from'] = min($data['period']['from'], $date);
        $data['period']['to'] = max($data['period']['to'], $date);

        $data['stats']['sessions'] = count($data['sessions']);
        $data['stats']['exercise_entries'] += count($entries);
        $data['stats']['set_entries'] += $setCount;
        $data['stats']['sets_with_weight_and_reps'] += $weightedSets;

        $month = substr($date, 0, 7);

        $data['stats']['sessions_by_month'][$month] =
            ($data['stats']['sessions_by_month'][$month] ?? 0) + 1;

        $encoded = json_encode(
            $data,
            JSON_PRETTY_PRINT |
            JSON_UNESCAPED_UNICODE |
            JSON_UNESCAPED_SLASHES |
            JSON_THROW_ON_ERROR
        );

        // Write to a temporary file first.
        $temp = tempnam(dirname($file), '.workout-');

        if (
            $temp === false ||
            file_put_contents($temp, $encoded) !== strlen($encoded)
        ) {
            throw new RuntimeException('Could not write temporary file.');
        }

        // Keep a backup of the previous version.
        if (!copy($file, $file . '.bak')) {
            throw new RuntimeException('Could not create backup.');
        }

        // Atomic replacement on the same filesystem.
        if (!rename($temp, $file)) {
            throw new RuntimeException('Could not replace training file.');
        }

        $temp = null;

    } finally {
        if ($temp !== null && is_file($temp)) {
            unlink($temp);
        }

        flock($lock, LOCK_UN);
        fclose($lock);
    }

    http_response_code(201);

    //UND success:
    //wir schrieben die session in den http body
    echo json_encode([
        'success' => true,
        'session_id' => $sessionId,
        'session' => $new_session,
    ]);

} catch (Throwable $e) {
    if (http_response_code() < 400) {
        http_response_code(
            $e instanceof InvalidArgumentException ? 422 : 500
        );
    }

    error_log('Gym save: ' . $e->getMessage());

    echo json_encode([
        'success' => false,
        'error' => $e instanceof InvalidArgumentException
            ? $e->getMessage()
            : 'Server error while saving.',
    ]);
}
