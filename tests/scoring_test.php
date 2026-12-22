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

namespace mod_teamready;

use mod_teamready\local\scoring;

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_teamready\local\scoring::class)]
/**
 * Points per try.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_teamready\local\scoring
 */
final class scoring_test extends \basic_testcase {
    /**
     * Settings a teacher may type.
     *
     * @return array[]
     */
    public static function settings(): array {
        return [
            'usual' => ['4,2,1,0', [4.0, 2.0, 1.0, 0.0]],
            'spaces and decimals' => [' 1 , 0.5 ,0.25', [1.0, 0.5, 0.25]],
            'one try only' => ['1', [1.0]],
            'rising' => ['1,2', null],
            'starts at zero' => ['0,0', null],
            'negative' => ['4,-1', null],
            'words' => ['four', null],
            'empty' => ['', null],
            'trailing comma' => ['4,2,', null],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('settings')]
    /**
     * Reads the setting.
     *
     * @dataProvider settings
     * @param string $setting
     * @param float[]|null $expected
     */
    public function test_parse(string $setting, ?array $expected): void {
        $this->assertSame($expected, scoring::parse($setting));
    }

    /**
     * Points fall with each wrong try and never go below zero.
     */
    public function test_earned(): void {
        $scoring = new scoring('4,2,1');
        $this->assertSame([4.0, 2.0, 1.0, 0.0, 0.0], array_map(fn($wrong) => $scoring->earned($wrong, true), [0, 1, 2, 3, 9]));
        $this->assertSame(0.0, $scoring->earned(0, false));
        $this->assertSame(4.0, $scoring->earned(3, false, true));
    }

    /**
     * Points become a grade.
     */
    public function test_grade(): void {
        $scoring = new scoring('4,2,1,0');
        $this->assertSame(50.0, $scoring->grade(6, 3, 100));
        $this->assertSame(0.0, $scoring->grade(6, 0, 100));
    }
}
