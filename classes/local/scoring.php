<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace mod_teamready\local;

/**
 * Points for the team test, from the number of wrong tries.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class scoring {
    /** @var float[] Points for a right answer at the first, second, third try and so on. */
    private array $scale;

    /**
     * Reads the points setting.
     *
     * @param string $setting Such as "4,2,1,0".
     */
    public function __construct(string $setting) {
        $this->scale = self::parse($setting) ?? [1.0];
    }

    /**
     * Reads "4, 2, 1, 0" into numbers.
     *
     * @param string $setting
     * @return float[]|null Null when it is not a list of falling points.
     */
    public static function parse(string $setting): ?array {
        $scale = [];
        foreach (explode(',', $setting) as $part) {
            $part = trim($part);
            if (!preg_match('/^\d{1,5}(\.\d{1,2})?$/', $part)) {
                return null;
            }
            $points = (float) $part;
            if ($scale && $points > end($scale)) {
                return null;
            }
            $scale[] = $points;
        }
        return $scale[0] > 0 ? $scale : null;
    }

    /**
     * Points for one full question.
     *
     * @return float
     */
    public function full(): float {
        return $this->scale[0];
    }

    /**
     * Points a right answer earns now.
     *
     * @param int $wrong Wrong tries so far.
     * @return float
     */
    public function next(int $wrong): float {
        return $this->scale[$wrong] ?? 0.0;
    }

    /**
     * Points a team has for one question.
     *
     * @param int $wrong Wrong tries.
     * @param bool $solved Whether the team found the right answer.
     * @param bool $accepted Whether an appeal was accepted.
     * @return float
     */
    public function earned(int $wrong, bool $solved, bool $accepted = false): float {
        if ($accepted) {
            return $this->full();
        }
        return $solved ? $this->next($wrong) : 0.0;
    }

    /**
     * Turns points into a grade.
     *
     * @param float $points
     * @param int $questions Number of questions.
     * @param float $max Maximum grade.
     * @return float
     */
    public function grade(float $points, int $questions, float $max): float {
        return $questions ? round($points / ($this->full() * $questions) * $max, 5) : 0.0;
    }

    /**
     * Points without needless zeros.
     *
     * @param float $points
     * @return string
     */
    public static function display(float $points): string {
        return format_float($points, 2, true, true);
    }
}
