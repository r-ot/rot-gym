<?php
declare(strict_types=1);

date_default_timezone_set('Europe/Vienna');

$rotAuthUser = $_SERVER['REMOTE_USER'] ?? '';

$rotUserFiles = [
    'reinsi' => __DIR__ . '/data/trainings.json',
];

if (!isset($rotUserFiles[$rotAuthUser])) {
    http_response_code(403);
    exit('Access denied.');
}

try {
    $rotData = json_decode(
        (string) file_get_contents($rotUserFiles[$rotAuthUser]),
        true,
        512,
        JSON_THROW_ON_ERROR
    );
} catch (Throwable $e) {
    http_response_code(500);
    exit('JSON loading failed: ' . $e->getMessage());
}

$rotExercises = $rotData['exercises'] ?? [];

usort($rotExercises, function ($a, $b) {
    return strcasecmp($a['name'], $b['name']);
});

function rotEsc($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>New Workout – SPLIT Gym</title>
    <link rel="stylesheet" href="assets/css/rot.css?v=1">

</head>
<body class="rot-page-new">
    <main class="rot-container">
        <p><a href="./">← Dashboard</a></p>
        <h1>New Workout</h1>
        <p>Logged in as <?= rotEsc($rotAuthUser) ?></p>

        <div class="rot-panel mb-2">
            <div class="rot-fields">
                <div class="rot-field">
                    <label for="rotDate">Date</label>
                    <input type="date" id="rotDate" value="<?= date('Y-m-d') ?>">
                </div>

                <div class="rot-field">
                    <label for="rotType">Workout Type</label>
                    <select id="rotType">
                        <option value="hard_a">Hard A</option>
                        <option value="hard_b">Hard B</option>
                        <option value="moderate_a">Mod A</option>
                        <option value="moderate_b">Mod B</option>
                        <option value="lower">Legs / Lower</option>
                    </select>
                </div>
            </div>

            <div class="rot-field">
                <label for="rotTitle">Title</label>
                <input type="text" id="rotTitle" placeholder="e.g. Hard A NEO7+">
            </div>

            <div class="rot-field">
                <label for="rotExercise">Exercise</label>
                <select id="rotExercise">
                    <?php foreach ($rotExercises as $rotExercise): ?>
                        <option value="<?= rotEsc($rotExercise['id']) ?>">
                            <?= rotEsc($rotExercise['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <button type="button" id="rotAddExercise" class="rot-btn rot-btn--secondary mb-2">
                + Add Exercise
            </button>

            <div id="rotExerciseList" class="mb-2"></div>

            <button type="button" id="rotSaveWorkout" class="rot-btn rot-btn--primary">
                Save Workout
            </button>
        </div>
    </main>


    <script>
        const rotExerciseSelect = document.querySelector('#rotExercise');
        const rotExerciseList = document.querySelector('#rotExerciseList');

        function rotAddSet(rotCard) {
            const rotRow = document.createElement('div');
            rotRow.className = 'rot-set-row';
            rotRow.style.cssText = 'display:flex;flex-wrap:wrap;gap:8px;margin:10px 0';

            rotRow.innerHTML = `
                <select class="rot-set-type" style="width:115px">
                    <option value="working">Working</option>
                    <option value="warmup">Warmup</option>
                    <option value="backoff">Backoff</option>
                </select>
                <input class="rot-set-weight" type="number" min="0" step="0.5"
                    placeholder="kg" aria-label="Weight" style="width:90px">
                <input class="rot-set-reps" type="number" min="0" step="1"
                    placeholder="Reps" aria-label="Reps" style="width:90px">
                <input class="rot-set-rir" type="text"
                    placeholder="RIR" aria-label="RIR" style="width:90px">
                <button type="button" class="rot-delete-set rot-btn rot-btn rot-btn--primary">✕</button>
            `;

            rotRow.querySelector('.rot-delete-set').addEventListener('click', () => {
                rotRow.remove();
            });

            rotCard.querySelector('.rot-set-list').appendChild(rotRow);
        }

        document.querySelector('#rotAddExercise').addEventListener('click', () => {
            const rotCard = document.createElement('div');
            rotCard.className = 'rot-exercise-card';
            rotCard.dataset.exerciseId = rotExerciseSelect.value;
            rotCard.style.cssText = 'border:1px solid var(--line);border-radius:12px;padding:16px;margin-top:16px';

            rotCard.innerHTML = `
                <div style="display:flex;justify-content:space-between;gap:12px">
                    <strong class="rot-exercise-name"></strong>
                    <button type="button" class="rot-delete-exercise rot-btn rot-btn--danger">Delete</button>
                </div>
                <div class="rot-set-list"></div>
                <button type="button" class="rot-add-set rot-btn rot-btn--primary">+ Add Set</button>
            `;

            rotCard.querySelector('.rot-exercise-name').textContent =
                rotExerciseSelect.selectedOptions[0].textContent.trim();

            rotCard.querySelector('.rot-delete-exercise').addEventListener('click', () => {
                rotCard.remove();
            });

            rotCard.querySelector('.rot-add-set').addEventListener('click', () => {
                rotAddSet(rotCard);
            });

            rotExerciseList.appendChild(rotCard);
            rotAddSet(rotCard);
        });


        //collect form data
        function rotGetWorkoutData() {
            const rotExercises = [...document.querySelectorAll('.rot-exercise-card')].map(card => {
                const rotSets = [...card.querySelectorAll('.rot-set-row')].map((row, index) => {
                    const weight = row.querySelector('.rot-set-weight').value.trim();
                    const reps = row.querySelector('.rot-set-reps').value.trim();
                    const rir = row.querySelector('.rot-set-rir').value.trim();

                    return {
                        order: index + 1,
                        set_type: row.querySelector('.rot-set-type').value,
                        weight_kg: weight === '' ? null : Number(weight),
                        reps: reps === '' ? null : Number(reps),
                        rir: rir
                    };
                });

                return {
                    exercise_id: card.dataset.exerciseId,
                    sets: rotSets
                };
            });

            return {
                date: document.querySelector('#rotDate').value,
                type: document.querySelector('#rotType').value,
                title: document.querySelector('#rotTitle').value.trim(),
                exercises: rotExercises
            };
        }

        
        //save handler call endpoint at /api/save-workout.php
        document.querySelector('#rotSaveWorkout').addEventListener('click', async () => {
            const rotWorkout = rotGetWorkoutData();
            const button = document.querySelector('#rotSaveWorkout');

            if (!rotWorkout.exercises.length) {
                alert('Please add at least one exercise.');
                return;
            }

            button.disabled = true;
            button.textContent = 'Saving...';

            try {
                const response = await fetch('api/save-workout.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-Gym-Request': '1'
                    },
                    body: JSON.stringify(rotWorkout)
                });

                const result = await response.json();

                if (!response.ok || !result.success) {
                    throw new Error(result.error || `HTTP ${response.status}`);
                }

                console.log('Workout saved:', result.session_id);
                console.log('Saved session:', result.session);

                window.location.href = './';

            } catch (error) {
                console.error('Save error:', error);
                alert('Saving failed: ' + error.message);

            } finally {
                button.disabled = false;
                button.textContent = 'Save Workout';
            }
        });





    </script>



</body>
</html>
