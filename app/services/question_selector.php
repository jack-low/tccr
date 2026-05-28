<?php

declare(strict_types=1);

function select_questions_with_ratio(array $questions, int $total, float $trueFalseRatio): array
{
    $questions = array_values($questions);
    $total = min($total, count($questions));

    if ($total <= 0) {
        return [];
    }

    $choice4 = array_values(array_filter($questions, fn(array $q): bool => ($q['type'] ?? '') === 'choice4'));
    $trueFalse = array_values(array_filter($questions, fn(array $q): bool => ($q['type'] ?? '') === 'true_false'));

    shuffle($choice4);
    shuffle($trueFalse);

    $desiredTrueFalseCount = (int)floor($total * $trueFalseRatio);

    if ($total >= 3 && count($trueFalse) > 0) {
        $desiredTrueFalseCount = max(1, $desiredTrueFalseCount);
    }

    $trueFalseCount = min(count($trueFalse), $desiredTrueFalseCount);
    $choice4Count = min(count($choice4), $total - $trueFalseCount);

    $selected = array_merge(
        array_slice($choice4, 0, $choice4Count),
        array_slice($trueFalse, 0, $trueFalseCount)
    );

    if (count($selected) < $total) {
        $selectedIds = array_map(fn(array $q): int => (int)$q['id'], $selected);

        $remaining = array_values(array_filter($questions, function (array $q) use ($selectedIds): bool {
            return !in_array((int)$q['id'], $selectedIds, true);
        }));

        shuffle($remaining);

        $selected = array_merge(
            $selected,
            array_slice($remaining, 0, $total - count($selected))
        );
    }

    shuffle($selected);

    return array_slice($selected, 0, $total);
}
