# Naqlah Sprint 3 integration test report

**8 December 2026 · In progress.** Tested local backend working tree based on ab8de7f, including uncommitted dashboard and roadmap changes. Deployed commit and dataset version unverified. Automated checks used in-memory SQLite and suite fixtures. No live student records were edited.

## Backend baseline

First run: 47 passed, 14 failed, one error (missing application key). Repeat with a temporary test key and explicit Python 3: 47 passed, 15 failed, 338 assertions. The welcome page now reaches rendering and lacks a Vite manifest. Building assets stopped on a remote font fetch. The extraction checks received HTTP 503. The local Python lacks spaCy and dependency installation could not resolve the pinned packages. Issue/PR links pending.

| ID       | Reproduction input (existing test)                                                                        | Expected / actual on repeat                           |
| -------- | --------------------------------------------------------------------------------------------------------- | ----------------------------------------------------- |
| LOCAL-01 | returns a successful response                                                                             | Expected response status code [200] but received 500. |
| LOCAL-02 | typed cv uses the approved sections and confirms or rejects one candidate at a time                       | Expected response status code [200] but received 503. |
| LOCAL-03 | structured cv input supports all three sections and no match is successful                                | Expected response status code [200] but received 503. |
| LOCAL-04 | course coverage only enters matching through confirmed practical evidence                                 | Expected response status code [200] but received 503. |
| LOCAL-05 | refreshing edited practical work replaces stale pending candidates and preserves decisions                | Expected response status code [200] but received 503. |
| LOCAL-06 | valid cv files flow through the real extractor and are saved privately with data set "('pdf')"            | Expected response status code [200] but received 503. |
| LOCAL-07 | valid cv files flow through the real extractor and are saved privately with data set "('docx')"           | Expected response status code [200] but received 503. |
| LOCAL-08 | valid cv files flow through the real extractor and are saved privately with data set "('txt')"            | Expected response status code [200] but received 503. |
| LOCAL-09 | invalid cv files leave storage and skills untouched with data set "dataset "empty""                       | Expected response status code [422] but received 503. |
| LOCAL-10 | invalid cv files leave storage and skills untouched with data set "dataset "blank""                       | Expected response status code [422] but received 503. |
| LOCAL-11 | invalid cv files leave storage and skills untouched with data set "dataset "corrupted pdf""               | Expected response status code [422] but received 503. |
| LOCAL-12 | invalid cv files leave storage and skills untouched with data set "dataset "corrupted docx""              | Expected response status code [422] but received 503. |
| LOCAL-13 | invalid cv files leave storage and skills untouched with data set "dataset "binary masquerading as text"" | Expected response status code [422] but received 503. |
| LOCAL-14 | process failures and malformed responses preserve all existing rows                                       | Expected response status code [200] but received 503. |
| LOCAL-15 | students can only access their own skills using API tokens                                                | Expected response status code [200] but received 503. |

## Live evidence

GET /api/profile with Accept application/json and no token should return 401. This runner could not resolve the Railway hostname and received no HTTP response. Deployment health is unknown. A previous user-reported production roadmap request hit PHP's 30-second execution limit. Deployment version and retest are pending.

| ID               | Sanitized input or action                                                                                               | Expected result                                                             | Actual / status                                                                                                                    |
| ---------------- | ----------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------- |
| J1–J4            | Team-defined primary journeys                                                                                           | Acceptance results per approved definitions                                 | Frontend repository identified. Team has no official journey names. See the working mapping below. Integrated browser run pending. |
| CV               | Synthetic CV mentioning Python, confirm candidate, select matching pathway, generate roadmap, complete activity, reload | Candidate becomes confirmed and completion appears on roadmap and dashboard | Pending live run                                                                                                                   |
| COURSE           | Course-only student                                                                                                     | Covered skill excluded from confirmed matching                              | Pending live run                                                                                                                   |
| SKILL            | Confirm a newly extracted required skill                                                                                | Matching and gap refresh                                                    | Pending live run                                                                                                                   |
| PATH             | Switch selected pathway and reload                                                                                      | Current selection and roadmap state reflect new path                        | Pending live run                                                                                                                   |
| ADAPT            | Complete activity, adapt, logout and login                                                                              | Completed activity stays complete                                           | Pending live run                                                                                                                   |
| MAJOR            | Register with Other                                                                                                     | Saved major survives login                                                  | Pending live run                                                                                                                   |
| PY-ERR / GEM-ERR | Controlled provider failure                                                                                             | Handled error and saved state preserved                                     | Pending live run                                                                                                                   |
| OWNER            | Two synthetic student accounts                                                                                          | Each sees only their own records                                            | Pending live run                                                                                                                   |

For each live attempt append deployed commits, dataset version, sanitized response or screenshot, issue/PR and repeat outcome.

## Workflow diagram input

```mermaid
flowchart TD
  UI["React student interface"] --> API["Laravel authenticated APIs"]
  API --> NLP["Python skill extraction"]
  NLP --> API
  API --> GEM["Gemini roadmap provider"]
  GEM --> API
  API --> DB["Database: candidates, confirmed skills, selected path, roadmap and progress"]
```

Diagram describes intended deployment wiring. React and live provider calls still require verification.

## Frontend integration review · 8 December 2026

Reviewed [frontend main at 586084d](https://github.com/DuhaNasir/Frontend-naqlah-D.Amal/tree/586084d3d6ced14d2c3b611df4cb038590890b5c). These observations come from source inspection. No browser request or live response was captured.

| UI step                             | Expected integration                                       | Observed implementation at reviewed commit                                                                                                                                 |
| ----------------------------------- | ---------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Register and sign in                | Laravel issues the session token                           | AuthPage selects the live submit handler when VITE_NAQLAH_LOCAL_AUTH=false. The default selects local auth. Runtime configuration unverified.                              |
| Upload CV                           | Laravel calls Python and returns candidates                | useCvUpload calls prepareCvReview from demoExtraction.js. First blocked step after live sign-in.                                                                           |
| Review extracted skills             | Confirm a server-issued candidate ID                       | useSkillReview uses demoExtraction and patches React context.                                                                                                              |
| Career matches                      | Laravel returns ranking and gaps for the signed-in student | CareersPage uses careerCatalog and careerMatching services.                                                                                                                |
| Generate roadmap                    | Laravel returns a persisted Gemini roadmap                 | RoadmapPage reads React state and roadmapService.                                                                                                                          |
| Complete activity, reload dashboard | Laravel persists completion and returns updated progress   | CourseDetailsPage patches state.completed. DashboardPage reads that state. The context writes a localStorage snapshot, so a reload alone cannot verify server persistence. |

Live journey status: blocked on frontend integration for the reviewed build. Verify a newer integrated build if available. The team uses descriptive working labels. No new live passes recorded.

## Practical-work and manual-confirmation regression run

Local working tree on ab8de7f, in-memory SQLite. Four PracticalWorkPageTest cases passed with 63 assertions. Inputs included synthetic HTML/PHP/SQL/Git work, CV and manual evidence, two student accounts and a simulated extractor outage. Verified edit/deletion cleanup, multi-source preservation, normalized manual addition, removal, account scoping and rollback on an extraction error. Python results were substituted in these regression cases. The full suite returned 50 passed and 15 failed (14 real-extractor cases and the welcome-page build check). Deployed revision, live retest and PR pending.

## Runnable API integration suite

Run `php artisan test tests/Feature/SprintThreeIntegrationTest.php` with the project's Python dependencies installed and SKILL_EXTRACTION_PYTHON pointing to that interpreter. The tests use the isolated test database, the pathway reference catalogue, real bearer tokens and API-created student records. Each test starts fresh.

To exercise actual Gemini generation, assessment and adaptation, run the same command with NAQLAH_LIVE_GEMINI=1 and the backend's GEMINI_API_KEY and GEMINI_MODEL set. The assessment uses a synthetic regional sales SQL project. If the generated activity requires other concepts, review the returned missingConcepts and supply a suitable project description through NAQLAH_SQL_PROJECT_EVIDENCE. A skipped assessment is pending. The dashboard progress route must be available for the final assertion.

| ID              | Input and expected result                                                                                                                                                                 |
| --------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| CV-MATCH        | Synthetic TXT CV naming Python. Verify extraction, pending state, real confirmation, AI pathway score and gap, and saved selection.                                                       |
| COURSE-WORK     | Course covering SQL, then a practical SQL lab. Only confirmed practical evidence changes matching.                                                                                        |
| INTEREST-PATH   | Save two answers, submit the full survey, select Web then Data Analytics. Verify ranking and restored selection on fresh login.                                                           |
| GEMINI-PROGRESS | Confirm Python, select Data Analytics, generate a plan, submit SQL evidence, confirm the next skill and adapt. Verify the completed item, version and progress after login.               |
| ISOLATION       | Two registered students with different selections. Verify each account's own profile and selection across authentication changes.                                                         |
| PROVIDER-FAIL   | Configure an unavailable Python executable and missing Gemini credentials in the test process. Verify handled errors, saved SQL confirmation, selection and absence of a partial roadmap. |

These case labels describe implemented coverage. React walkthrough evidence is pending. The local run had three passes, two extractor HTTP 503 failures and one skipped live Gemini case. The local interpreter lacks extractor dependencies.

## Four primary journey labels

The team has no official names. J1 follows the documented example. J2–J4 are additional working labels grouping documented cases and related student actions.

| Journey                                                  | Runnable coverage                                                                                                                                         |
| -------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------- |
| J1 · CV to completed roadmap activity                    | CV-MATCH checks extraction and gap changes. GEMINI-PROGRESS follows confirmation, matching, pathway selection, generation, project assessment and reload. |
| J2 · Course to confirmed practical skill (additional)    | COURSE-WORK checks course-only state and the transition after the student confirms practical evidence.                                                    |
| J3 · Interests to a changed pathway (additional)         | INTEREST-PATH checks partial and submitted surveys, selection changes and re-login.                                                                       |
| J4 · Returning student with an adapted plan (additional) | GEMINI-PROGRESS checks a new confirmation after completion, plan adaptation and restored progress.                                                        |
