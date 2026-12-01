# Sprint 2 career matching handoff

The API reads the signed-in student's confirmed skills, each pathway's distinct requirements, and saved interest ratings. It calculates both scores independently and sorts by the applicable score. It calculates the scores again on each request, so confirming or removing a skill updates the recommendations and gap on the next fetch.

For example, if Web requires HTML, CSS and JavaScript, confirming HTML gives it a Skill Match of 33.33%. An interest rating of 3 gives Web an Interest Match of 50%. With no confirmed skills, Web can be ranked by its 50% interest score. As soon as the student has confirmed skills, it is ranked by its 33.33% skill score, while the API can still show the 50% interest score.

## Frontend contract

Send `Accept: application/json` and `Authorization: Bearer <token>` on each request. Send `Content-Type: application/json` with PUT requests.

| Request                        | Response or body                                                                                                                                                         |
| ------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| GET /api/career-paths          | Catalog in `careers`, with `path_id`, `name` and `profile_version`.                                                                                                      |
| GET /api/career-matches        | `ranking_basis`, `confirmed_skill_count`, sorted `careers` and `selected_path_id`. Career entries contain both scores, the number of valid interest answers and the gap. |
| GET /api/career-paths/{pathId} | One personalized `career` and `selected_path_id`. Unknown pathway returns 404.                                                                                           |
| GET /api/interest-questions    | `questions` with `question_id`, `path_id` and `question_text`.                                                                                                           |
| GET /api/interest-answers      | Saved `answers` with `question_id`, `path_id`, `type` and `rating`.                                                                                                      |
| PUT /api/interest-answers      | Upserts only the supplied answers and returns the student's saved answers. Invalid batches return 422.                                                                   |
| GET /api/career-selection      | `selected_path_id`, or `null` before any selection.                                                                                                                      |
| PUT /api/career-selection      | Body `{"path_id": 1}`. Returns the saved `selected_path_id`. Unknown pathway returns 404.                                                                                |

Interest save example, using IDs from the question endpoint:

```json
{
    "answers": [
        { "question_id": 1, "type": "rating", "rating": 3 },
        { "question_id": 2, "type": "do_not_understand" }
    ]
}
```

- Skill Match divides the number of distinct required skills the student confirmed by the number of distinct required skills. A score of zero means the comparison was possible and there was no overlap. `null` means no confirmations or no requirements.
- Interest Match converts the mean of numeric 1–5 ratings to a 0–100 score using `(mean - 1) * 25`. A saved non-rating is represented by a database row with a null rating. An unanswered question has no row. A pathway with zero numeric answers returns `null`.
- With confirmed skills the API sorts by Skill Match. Otherwise it sorts by Interest Match. Unscored paths follow scored paths. Ties use ascending pathway ID, and rounding to two decimals happens after sorting. `ranking_basis: null` means there are no scores for the applicable ranking method.
- The `foundational` gap state contains only `foundational_skills`. `conventional` provides `required`, `matched` and `missing`. `complete` uses the same shape with an empty `missing` list. `requirements_unavailable` means the student has confirmed skills but the pathway has no requirements to compare.
- For Shaima, the chosen path can be set before the student has either score. It is stored separately from the recommendation order. Choosing a different path preserves selection history and sets the new current value. Repeating the same selection does not create another row.

## Expected and actual

Observed in Laravel HTTP requests using real Sanctum bearer tokens and an isolated SQLite demo database. See [sprint-2-matching-actual.json](./sprint-2-matching-actual.json) for responses and [CareerMatchingTest.php](../tests/Feature/CareerMatchingTest.php) for assertions.

| Case                        | Expected                                                            | Observed                                                                    |
| --------------------------- | ------------------------------------------------------------------- | --------------------------------------------------------------------------- |
| No confirmations or answers | No scores or ranking basis, foundational state                      | 200, both scores and ranking basis null, foundational state                 |
| Only “I do not understand”  | Saved explicitly and excluded from scoring                          | 200, saved as `do_not_understand` with null rating, Interest Match null     |
| Web rating 3, Data rating 5 | Rank Data 100, then Web 50                                          | 200, Data 100 then Web 50                                                   |
| Confirm HTML                | Web 33.33%, Data 0%, Web first even though Data has higher interest | 200, skill ranking with Web first, HTML matched, CSS and JavaScript missing |
| Change confirmation to SQL  | Data 50%, Web 0%, Data first                                        | 200, Data first at 50% and Web at 0%                                        |
| Unknown pathway             | 404                                                                 | 404                                                                         |
| Submit rating 6             | 422                                                                 | 422                                                                         |
| Select and read Web         | Same saved ID on both requests                                      | Both returned 200 and the same ID                                           |
| Team plan worked example    | Python and SQL cover 2/4, Git and Linux missing                     | Passed, 50% and exactly Git and Linux missing                               |

All seven matching tests passed with 81 assertions. The existing full-suite homepage test requires a built Vite manifest and failed without it. The Postman collection is ready to import. The execution environment blocked binding a local HTTP port, so the response evidence came from Laravel's HTTP kernel. PostgreSQL execution also remains unverified in this environment.

## Run the demo locally

From the backend directory, with Composer dependencies installed, use an isolated SQLite file so the demo paths stay out of your project database.

```sh
export DB_CONNECTION=sqlite
export DB_DATABASE="$(mktemp /tmp/naqlah-matching.XXXXXX)"
export APP_ENV=local
export APP_KEY="base64:$(openssl rand -base64 32)"
php artisan migrate
php artisan db:seed --class=SprintTwoMatchingDemoSeeder
php artisan serve
```

Import [Naqlah-Sprint-2-Matching.postman_collection.json](./Naqlah-Sprint-2-Matching.postman_collection.json) and run the collection in order. It registers a fresh student, discovers seeded IDs, and checks the API replies. The confirmed-skill changes are exercised by the automated tests, which you can run from a terminal with `vendor/bin/pest --filter CareerMatchingTest`. Use the default SQLite configuration in `phpunit.xml` or explicitly set a disposable test database.

For live integration, sync with Wed on writing confirmed skills to `student_skills` with a non-null `confirmed_at`. Import the approved five pathway profiles with canonical skill IDs, score-eligible distinct requirements, foundational flags, and the corresponding `profile_version`. Load the approved interest questionnaire with pathway IDs. The draft CSV was not imported. Refal's separate `matching_gap_test_cases.xlsx` was unavailable, so the worked example and edge cases above are the current evidence. These synthetic checks measure calculation and API behavior. Recommendation validity needs evaluation using the approved profiles.
