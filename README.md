# Team readiness test (mod_teamready)

[![Moodle](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)](https://moodledev.io/general/releases)
[![PHP](https://img.shields.io/badge/PHP-8.1%20to%208.4-777bb4)](https://www.php.net/supported-versions.php)
[![License: GPL v3](https://img.shields.io/badge/license-GPL%20v3-blue)](LICENSE)

The readiness test of team-based learning as one activity. Students answer a short test alone. Then each team takes the same test together on a scratch card that shows at once whether an answer is right. Teams can argue in writing against a question. Both results go to the gradebook, and the teacher sees which questions to teach again.

![The scratch card of a team](docs/screenshots/card.png)

## The four phases

You open each phase with a button, or give it a date.

| Phase | What happens |
| --- | --- |
| Individual test | Each student answers alone. Answers are saved as they are chosen. Nobody is told what is right |
| Team test | The team agrees on an answer and scratches it. A wrong answer costs points and they try again. Every member sees the same card within a few seconds, and who scratched is recorded |
| Appeals | A team that lost points on a question can say in writing why it was wrong or unclear. The teacher accepts or refuses, with a reply. Accepted gives that team full points |
| Closed | The individual and the team grade go to the gradebook. From the appeals on students see the right answers, so no test can be opened again. A later decision on an appeal sends the team's grade again |

![The teacher's page while teams work](docs/screenshots/teacher.png)

## What to know before class

- **Questions** come from the question bank: multiple choice with exactly one right answer. The version you pick is the version students see, also when someone edits the question later.
- **Teams** are the groups of the course, or of one grouping. A student has to be in exactly one. The Teams page lists who is in none or in several, and can spread students without a team over new groups at random.
- **Teams are fixed when the team test opens.** A student who changes group later stays in the first team until you press "Use the groups as they are now".
- **Open tests are handed in when the team test opens**, with the answers saved so far. After that nobody can start the individual test.
- **Points per try** are a setting, 4,2,1,0 at first. There is no standard scale, so use the one your course uses.
- **The right answer stays on the server** until a team scratches it or the team test is over.
- In separate groups, teachers without access to all groups see and decide only for their own groups.

## Install

Needs Moodle 4.5 to 5.3. Copy this directory to `mod/teamready` (Moodle 5.1 and later: `public/mod/teamready`) and visit Site administration, Notifications.

Phases with a date are opened by a scheduled task that runs every minute, so cron has to run. They also open when someone visits the activity.

## Permissions

| Capability | Default roles | Allows |
| --- | --- | --- |
| `mod/teamready:attempt` | Student | Take part |
| `mod/teamready:manage` | Teacher, manager | Pick questions, make teams, open phases |
| `mod/teamready:viewreports` | Non-editing teacher, teacher, manager | See progress and results |
| `mod/teamready:decideappeals` | Non-editing teacher, teacher, manager | Accept or refuse appeals |

## Not in this version

Peer evaluation, other question types, application exercises, and screens in the Moodle app (the web services for it are there).

## Privacy

A data request covers the individual test, the team, what the person scratched and the appeals they wrote or decided. Deleting a person removes their test and their place in the team. The team's card and appeals stay, without the name, because they are the work of the whole team.

## Who made it

[DevLMS](https://devlms.com) builds custom Moodle plugins.

## Sponsors

<!-- sponsors:start -->
No sponsors yet. [Sponsor this plugin](https://devlms.com/sponsors/?plugin=mod_teamready): your name or logo, with a link to your site, goes here and on [devlms.com/sponsors](https://devlms.com/sponsors/).
<!-- sponsors:end -->

## License

GNU GPL v3 or later.
