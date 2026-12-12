# Authentication and account management: test cases

## Scope

Covered: everything the application currently does, which is the Breeze Blade authentication stack and account management.

- Home page (`GET /`) and the dashboard (`GET /dashboard`).
- Guest-only and authenticated-only route groups (`routes/auth.php`, `routes/web.php`).
- Registration, login (including login rate limiting and "remember me"), logout.
- Forgot password (reset link) and password reset.
- Email verification (prompt, signed link, resend).
- Password confirmation.
- Password update.
- Profile view, profile update, account deletion.

Not covered:

- Front-end behaviour (Alpine.js dropdowns, modals, Tailwind styling). There is no browser-test tooling installed (`laravel/dusk` is not a dependency).
- Mail delivery and the content of framework notifications beyond the link they carry. These are framework code.
- Behaviour the application does not have. Such gaps are listed under "Cases not automated" and reported as findings.

Test environment: PHPUnit 12 feature tests with `RefreshDatabase`. Runs on SQLite in memory (default `phpunit.xml`) and on MySQL 8 (`sfigms_test` database, `utf8mb4_unicode_ci` connection collation).

Result column: `Pass` means the case passed on both SQLite and MySQL unless stated otherwise. Last run: 2026-12-12.

## Home page and dashboard

| ID | Title | Preconditions | Steps | Expected result | Priority | Type | Automated by | Result |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| TC-AUTH-001 | Home page renders | None | GET `/` | 200 | High | Functional | `ExampleTest::test_the_application_returns_a_successful_response` | Pass |
| TC-AUTH-002 | Guest sees login and register links on home page | Guest | GET `/` | 200, `welcome` view, links to `/login` and `/register`, no dashboard link | Medium | Functional | `HomePageTest::test_guest_sees_login_and_register_links` | Pass |
| TC-AUTH-003 | Authenticated user sees dashboard link on home page | Logged in | GET `/` | 200, link to `/dashboard`, no login or register link | Medium | Functional | `HomePageTest::test_authenticated_user_sees_dashboard_link_instead_of_login_and_register` | Pass |
| TC-AUTH-004 | Guest cannot reach the dashboard | Guest | GET `/dashboard` | Redirect to `/login` | High | Access control | `DashboardTest::test_guest_is_redirected_to_login` | Pass |
| TC-AUTH-005 | Verified user sees the dashboard | Logged in, verified | GET `/dashboard` | 200, `dashboard` view, "You're logged in!" | High | Functional | `DashboardTest::test_verified_user_sees_the_dashboard` | Pass |
| TC-AUTH-006 | User name is escaped in the navigation | User name contains `<script>` | GET `/dashboard` | Name rendered as `&lt;script&gt;`; raw script absent | High | Security | `DashboardTest::test_navigation_escapes_the_user_name` | Pass |

## Route access control

| ID | Title | Preconditions | Steps | Expected result | Priority | Type | Automated by | Result |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| TC-AUTH-010 | Guest is redirected to login from every authenticated route | Guest | Request each of: GET dashboard, GET/PATCH/DELETE profile, GET verify-email, GET verify-email link, POST verification notification, GET/POST confirm-password, PUT password, POST logout | Redirect to `/login`; still a guest | High | Access control | `RouteAccessTest::test_guest_is_redirected_to_login_from_authenticated_route` (11 data sets) | Pass |
| TC-AUTH-011 | Authenticated user is redirected away from every guest-only route | Logged in | Request each of: GET/POST register, GET/POST login, GET/POST forgot-password, GET reset-password/{token}, POST reset-password | Redirect to `/dashboard`; still logged in as the same user | High | Access control | `RouteAccessTest::test_authenticated_user_is_redirected_to_dashboard_from_guest_route` (8 data sets) | Pass |
| TC-AUTH-012 | Logged-in user cannot register a second account | Logged in | POST `/register` with a valid new account | No user created; still logged in as original user | Medium | Access control | `RouteAccessTest::test_authenticated_user_cannot_register_another_account` | Pass |
| TC-AUTH-013 | Logout does not accept GET | Logged in | GET `/logout` | 405; still logged in | Medium | Security | `RouteAccessTest::test_logout_rejects_get_requests_with_405` | Pass |

## Registration

| ID | Title | Preconditions | Steps | Expected result | Priority | Type | Automated by | Result |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| TC-AUTH-020 | Registration screen renders | Guest | GET `/register` | 200 | Medium | Functional | `RegistrationTest::test_registration_screen_can_be_rendered` | Pass |
| TC-AUTH-021 | Valid registration logs the user in | Guest | POST valid name, email, password, confirmation | Logged in; redirect to `/dashboard` | High | Functional | `RegistrationTest::test_new_users_can_register` | Pass |
| TC-AUTH-022 | Registration stores a hashed password and fires `Registered` | Guest | POST valid payload | User row with name, unverified; stored password is a hash that matches; `Registered` dispatched for that user | High | Functional | `RegistrationTest::test_registration_stores_the_user_with_a_hashed_password_and_dispatches_registered` | Pass |
| TC-AUTH-023 | Registration ignores extra attributes (mass assignment) | Guest | POST valid payload plus `email_verified_at`, `remember_token`, `id` | User is unverified; remember token and id not taken from input | High | Security | `RegistrationTest::test_registration_ignores_attributes_that_are_not_in_the_form` | Pass |
| TC-AUTH-024 | All fields required | Guest | POST empty payload | "The name/email/password field is required."; no user; guest | High | Validation | `RegistrationTest::test_registration_rejects_empty_payload_with_required_messages` | Pass |
| TC-AUTH-025 | Name must be a string | Guest | POST `name[]` | "The name field must be a string." | Low | Validation | `RegistrationTest::test_registration_rejects_invalid_field` ("name is not a string") | Pass |
| TC-AUTH-026 | Name max 255 characters | Guest | POST 256-character name | "The name field must not be greater than 255 characters." | Medium | Validation | `RegistrationTest::test_registration_rejects_invalid_field` ("name longer than 255") | Pass |
| TC-AUTH-027 | Email must be a string | Guest | POST `email[]` | "The email field must be a string." | Low | Validation | `RegistrationTest::test_registration_rejects_invalid_field` ("email is not a string") | Pass |
| TC-AUTH-028 | Email must be well formed | Guest | POST `not-an-email` | "The email field must be a valid email address." | High | Validation | `RegistrationTest::test_registration_rejects_invalid_field` ("email malformed") | Pass |
| TC-AUTH-029 | Email must be lower case | Guest | POST `New.User@Example.com` | "The email field must be lowercase."; no user | Medium | Validation | `RegistrationTest::test_registration_rejects_invalid_field` ("email has upper case") | Pass |
| TC-AUTH-030 | Email longer than 254 characters is rejected | Guest | POST a 255-character and a 256-character address | 255: "must be a valid email address." (framework email rule caps at 254); 256: also "must not be greater than 255 characters." | Low | Validation | `RegistrationTest::test_registration_rejects_invalid_field` ("email of 255 characters", "email longer than 255") | Pass |
| TC-AUTH-031 | Password minimum 8 characters | Guest | POST 7-character password | "The password field must be at least 8 characters." | High | Validation | `RegistrationTest::test_registration_rejects_invalid_field` ("password shorter than 8") | Pass |
| TC-AUTH-032 | Password confirmation must match | Guest | POST mismatched or missing confirmation | "The password field confirmation does not match." | High | Validation | `RegistrationTest::test_registration_rejects_invalid_field` ("password confirmation mismatch", "password confirmation missing") | Pass |
| TC-AUTH-033 | Boundary values accepted | Guest | POST 255-character name, 254-character email, 8-character password | Valid; user stored | Medium | Edge case | `RegistrationTest::test_registration_accepts_a_255_character_name_and_a_254_character_email` | Pass |
| TC-AUTH-034 | Duplicate email rejected | User with the email exists | POST same email | "The email has already been taken."; one user; guest | High | Validation | `RegistrationTest::test_registration_rejects_an_email_that_is_already_registered` | Pass |
| TC-AUTH-035 | Password not flashed back as old input | Guest | POST invalid email | Name kept as old input; password and confirmation not in old input | Medium | Security | `RegistrationTest::test_registration_does_not_keep_the_password_in_old_input` | Pass |

## Login

| ID | Title | Preconditions | Steps | Expected result | Priority | Type | Automated by | Result |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| TC-AUTH-040 | Login screen renders | Guest | GET `/login` | 200 | Medium | Functional | `AuthenticationTest::test_login_screen_can_be_rendered` | Pass |
| TC-AUTH-041 | Valid credentials log in | User exists | POST email and password | Logged in; redirect to `/dashboard` | High | Functional | `AuthenticationTest::test_users_can_authenticate_using_the_login_screen` | Pass |
| TC-AUTH-042 | Wrong password does not log in | User exists | POST wrong password | Guest | High | Functional | `AuthenticationTest::test_users_can_not_authenticate_with_invalid_password` | Pass |
| TC-AUTH-043 | Wrong password shows generic message | User exists | POST wrong password from `/login` | Back to `/login`; "These credentials do not match our records."; email kept, password not kept as old input | High | Security | `AuthenticationTest::test_invalid_password_returns_generic_failure_message` | Pass |
| TC-AUTH-044 | Unknown email shows the same message (no enumeration) | None | POST unknown email | Same generic message; guest | High | Security | `AuthenticationTest::test_unknown_email_returns_the_same_message_as_a_wrong_password` | Pass |
| TC-AUTH-045 | Email and password required | Guest | POST empty payload | "The email/password field is required." | High | Validation | `AuthenticationTest::test_login_rejects_empty_payload_with_required_messages` | Pass |
| TC-AUTH-046 | Email must be well formed | Guest | POST `not-an-email` | "The email field must be a valid email address." | Medium | Validation | `AuthenticationTest::test_login_rejects_malformed_email_address` | Pass |
| TC-AUTH-047 | Credentials must be strings | Guest | POST `email[]`, `password[]` | "must be a string." for both | Low | Validation | `AuthenticationTest::test_login_rejects_non_string_credentials` | Pass |
| TC-AUTH-048 | Login returns to the intended URL | Guest visited `/profile` first | POST valid credentials | Redirect to `/profile` | Medium | Functional | `AuthenticationTest::test_login_redirects_to_the_intended_url` | Pass |
| TC-AUTH-049 | "Remember me" sets the recaller cookie | User exists | POST valid credentials with `remember=on` | `remember_web_*` cookie set; remember token stored | Medium | Functional | `AuthenticationTest::test_remember_me_sets_the_recaller_cookie_and_stores_a_remember_token` | Pass |
| TC-AUTH-050 | No recaller cookie without "remember me" | User exists | POST valid credentials only | No `remember_web_*` cookie | Low | Functional | `AuthenticationTest::test_login_without_remember_me_does_not_set_the_recaller_cookie` | Pass |
| TC-AUTH-051 | Email is matched case-insensitively | User `mixed.case@example.com` | POST `Mixed.Case@Example.COM` with correct password | Logged in | Medium | Edge case | `AuthenticationTest::test_login_email_is_matched_case_insensitively` | Fail on SQLite; Pass on MySQL (defect D2) |
| TC-AUTH-052 | Sixth attempt is locked out after five failures | 5 failed attempts for the email and IP | POST correct password | "Too many login attempts. Please try again in 60 seconds."; guest; `Lockout` dispatched | High | Security | `AuthenticationTest::test_sixth_login_attempt_is_locked_out_after_five_failures` | Pass |
| TC-AUTH-053 | Fifth attempt is still allowed | 4 failed attempts | POST correct password | Logged in | Medium | Edge case | `AuthenticationTest::test_fifth_failed_attempt_is_not_yet_locked_out` | Pass |
| TC-AUTH-054 | Lockout expires after 60 seconds | Locked out | Wait 61 s, POST correct password | Logged in | Medium | Security | `AuthenticationTest::test_lockout_expires_after_sixty_seconds` | Pass |
| TC-AUTH-055 | Successful login clears the failure counter | 4 failures, then success, logout | 4 more failures, then POST correct password | Logged in | Medium | Security | `AuthenticationTest::test_successful_login_resets_the_failed_attempt_counter` | Pass |
| TC-AUTH-056 | Changing email letter case does not bypass the lockout | 5 failures with `VICTIM@example.com` | POST `victim@example.com`, correct password | Locked out | High | Security | `AuthenticationTest::test_lockout_counts_attempts_regardless_of_email_letter_case` | Pass |
| TC-AUTH-057 | Lockout is per email | Email A locked out | POST valid credentials for email B from the same IP | B logged in | Medium | Security | `AuthenticationTest::test_lockout_of_one_email_does_not_block_another_email_from_the_same_ip` | Pass |
| TC-AUTH-058 | Lockout is per IP | Email locked out from 10.0.0.1 | POST valid credentials from 10.0.0.2 | Logged in | Low | Security | `AuthenticationTest::test_lockout_of_one_ip_does_not_block_the_same_email_from_another_ip` | Pass |
| TC-AUTH-059 | Session ID is regenerated on login (session fixation) | Guest with a session | Log in, compare session IDs | New session ID | High | Security | Manual: the array session driver used in tests issues a new ID per request, so a before/after comparison proves nothing. Check in a browser: note the session cookie before and after login. | Not run |
| TC-AUTH-060 | CSRF token required on login and other POST forms | Guest | POST `/login` without `_token` | 419 | High | Security | Manual: Laravel skips CSRF verification while running tests (`runningUnitTests()`). Check in a browser or with curl against a running server. | Not run |

## Logout

| ID | Title | Preconditions | Steps | Expected result | Priority | Type | Automated by | Result |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| TC-AUTH-065 | Logout logs the user out | Logged in | POST `/logout` | Guest; redirect to `/` | High | Functional | `AuthenticationTest::test_users_can_logout` | Pass |
| TC-AUTH-066 | Logout invalidates the session and regenerates the CSRF token | Logged in with session data | POST `/logout` | Session data gone; new CSRF token; guest | High | Security | `AuthenticationTest::test_logout_invalidates_the_session_and_regenerates_the_csrf_token` | Pass |
| TC-AUTH-067 | Logged-out user cannot reach the dashboard | Logged out | GET `/dashboard` | Redirect to `/login` | Medium | Access control | `AuthenticationTest::test_logged_out_user_can_no_longer_reach_the_dashboard` | Pass |

## Forgot password and password reset

| ID | Title | Preconditions | Steps | Expected result | Priority | Type | Automated by | Result |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| TC-AUTH-070 | Forgot-password screen renders | Guest | GET `/forgot-password` | 200 | Medium | Functional | `PasswordResetTest::test_reset_password_link_screen_can_be_rendered` | Pass |
| TC-AUTH-071 | Reset link is emailed | User exists | POST email | `ResetPassword` notification sent to the user | High | Functional | `PasswordResetTest::test_reset_password_link_can_be_requested` | Pass |
| TC-AUTH-072 | Reset link request confirms and stores a token | User exists | POST email | Back with "We have emailed your password reset link."; token row stored | High | Functional | `PasswordResetTest::test_reset_link_request_shows_confirmation_status` | Pass |
| TC-AUTH-073 | Email required for reset link | Guest | POST empty | "The email field is required."; nothing sent | Medium | Validation | `PasswordResetTest::test_reset_link_request_rejects_missing_email` | Pass |
| TC-AUTH-074 | Email must be well formed for reset link | Guest | POST `not-an-email` | "must be a valid email address."; nothing sent | Medium | Validation | `PasswordResetTest::test_reset_link_request_rejects_malformed_email` | Pass |
| TC-AUTH-075 | Unknown email on reset-link request | None | POST unknown email | "We can't find a user with that email address."; email kept; nothing sent (current behaviour; see finding F1) | Medium | Security | `PasswordResetTest::test_reset_link_request_for_unknown_email_reports_that_no_user_exists` | Pass |
| TC-AUTH-076 | Reset-link email matched case-insensitively | User `mixed.case@example.com` | POST `Mixed.Case@Example.COM` | Notification sent to the user | Medium | Edge case | `PasswordResetTest::test_reset_link_request_matches_email_case_insensitively` | Fail on SQLite; Pass on MySQL (defect D2) |
| TC-AUTH-077 | Second reset-link request within 60 s is throttled | Link sent 59 s ago | POST same email | "Please wait before retrying."; only one notification | Medium | Security | `PasswordResetTest::test_second_reset_link_request_within_sixty_seconds_is_throttled` | Pass |
| TC-AUTH-078 | Reset link can be requested again after 60 s | Link sent 61 s ago | POST same email | No error; second notification sent | Low | Edge case | `PasswordResetTest::test_reset_link_can_be_requested_again_after_sixty_seconds` | Pass |
| TC-AUTH-079 | Reset screen renders from the emailed link | Link requested | GET `/reset-password/{token}` | 200 | High | Functional | `PasswordResetTest::test_reset_password_screen_can_be_rendered` | Pass |
| TC-AUTH-080 | Reset screen prefills email and token | Guest | GET `/reset-password/some-token?email=prefill@example.com` | Email and token in the form | Low | Functional | `PasswordResetTest::test_reset_password_screen_prefills_the_email_from_the_query_string` | Pass |
| TC-AUTH-081 | Reset screen escapes the email query parameter | Guest | GET with `email="><script>…` | Script escaped; raw script absent | High | Security | `PasswordResetTest::test_reset_password_screen_escapes_the_email_query_parameter` | Pass |
| TC-AUTH-082 | Valid token resets the password | Link requested | POST token, email, new password, confirmation | No errors; redirect to `/login` | High | Functional | `PasswordResetTest::test_password_can_be_reset_with_valid_token` | Pass |
| TC-AUTH-083 | Successful reset: hash, remember token, token deleted, event, not logged in | Valid token | POST valid reset | "Your password has been reset."; new hash; remember token rotated; token row deleted; guest; `PasswordReset` dispatched | High | Functional | `PasswordResetTest::test_successful_reset_updates_password_rotates_remember_token_and_dispatches_event` | Pass |
| TC-AUTH-084 | New password works for login | Password reset | POST `/login` with new password | Logged in | High | Functional | `PasswordResetTest::test_user_can_log_in_with_the_new_password_after_reset` | Pass |
| TC-AUTH-085 | Invalid token rejected | User exists | POST with a made-up token | "This password reset token is invalid."; email kept; password unchanged | High | Security | `PasswordResetTest::test_reset_with_invalid_token_is_rejected_and_password_is_unchanged` | Pass |
| TC-AUTH-086 | Token of user A cannot reset user B | Token for A | POST A's token with B's email | Invalid token; B's password unchanged | High | Security | `PasswordResetTest::test_reset_token_of_one_user_cannot_reset_another_users_password` | Pass |
| TC-AUTH-087 | Token expires after 60 minutes | Token 61 min old | POST valid reset | Invalid token; password unchanged | High | Security | `PasswordResetTest::test_reset_token_expires_after_sixty_minutes` | Pass |
| TC-AUTH-088 | Token is single use | Token already used | POST again with the same token | Invalid token; first new password still in force | High | Security | `PasswordResetTest::test_reset_token_cannot_be_used_twice` | Pass |
| TC-AUTH-089 | Unknown email on reset | None | POST any token with unknown email | "We can't find a user with that email address." (see F1) | Low | Security | `PasswordResetTest::test_reset_for_unknown_email_reports_that_no_user_exists` | Pass |
| TC-AUTH-090 | Token, email, password required | Guest | POST empty | Required messages for token, email, password | Medium | Validation | `PasswordResetTest::test_reset_rejects_empty_payload_with_required_messages` | Pass |
| TC-AUTH-091 | Reset field rules (email format, min 8, confirmation) | Valid token | POST with each invalid field | Matching message; password unchanged | High | Validation | `PasswordResetTest::test_reset_rejects_invalid_field_and_keeps_the_password` (3 data sets) | Pass |

## Email verification

| ID | Title | Preconditions | Steps | Expected result | Priority | Type | Automated by | Result |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| TC-AUTH-100 | Verification prompt renders for unverified user | Unverified | GET `/verify-email` | 200 | Medium | Functional | `EmailVerificationTest::test_email_verification_screen_can_be_rendered` | Pass |
| TC-AUTH-101 | Verification prompt redirects verified user | Verified | GET `/verify-email` | Redirect to `/dashboard` | Low | Functional | `EmailVerificationTest::test_verification_prompt_redirects_verified_user_to_dashboard` | Pass |
| TC-AUTH-102 | Signed link verifies the email | Unverified | GET signed link | Verified; `Verified` dispatched; redirect `/dashboard?verified=1` | High | Functional | `EmailVerificationTest::test_email_can_be_verified` | Pass |
| TC-AUTH-103 | Wrong hash does not verify | Unverified | GET signed link with wrong hash | Not verified | High | Security | `EmailVerificationTest::test_email_is_not_verified_with_invalid_hash` | Pass |
| TC-AUTH-104 | Wrong hash returns 403 | Unverified | GET signed link with wrong hash | 403 | Medium | Security | `EmailVerificationTest::test_verification_link_with_invalid_hash_returns_403` | Pass |
| TC-AUTH-105 | Another user's link returns 403 | Logged in as B | GET A's signed link | 403; neither A nor B verified | High | Security | `EmailVerificationTest::test_verification_link_of_another_user_returns_403_and_verifies_nobody` | Pass |
| TC-AUTH-106 | Expired link returns 403 | Link 61 min old | GET link | 403; not verified | High | Security | `EmailVerificationTest::test_expired_verification_link_returns_403` | Pass |
| TC-AUTH-107 | Tampered signature returns 403 | Unverified | GET link with altered signature | 403; not verified | High | Security | `EmailVerificationTest::test_verification_link_with_tampered_signature_returns_403` | Pass |
| TC-AUTH-108 | Unsigned link returns 403 | Unverified | GET `/verify-email/{id}/{hash}` without signature | 403; not verified | High | Security | `EmailVerificationTest::test_unsigned_verification_link_returns_403` | Pass |
| TC-AUTH-109 | Already verified user: no change, no event | Verified | GET own signed link | Redirect `/dashboard?verified=1`; timestamp unchanged; no `Verified` event | Low | Edge case | `EmailVerificationTest::test_already_verified_user_is_redirected_without_dispatching_verified` | Pass |
| TC-AUTH-110 | Verification link throttled at 6 per minute | Logged in | GET link 7 times | 7th returns 429 | Medium | Security | `EmailVerificationTest::test_verification_link_is_throttled_after_six_requests_per_minute` | Pass |
| TC-AUTH-111 | Resend sends a notification | Unverified | POST `/email/verification-notification` | Back with status `verification-link-sent`; `VerifyEmail` sent | High | Functional | `EmailVerificationTest::test_resend_sends_a_verification_notification_to_unverified_user` | Pass |
| TC-AUTH-112 | Resend for verified user sends nothing | Verified | POST resend | Redirect to `/dashboard`; nothing sent | Low | Edge case | `EmailVerificationTest::test_resend_redirects_verified_user_to_dashboard_without_sending` | Pass |
| TC-AUTH-113 | Resend throttled at 6 per minute | Unverified | POST resend 7 times | 7th returns 429; exactly 6 notifications | Medium | Security | `EmailVerificationTest::test_resend_is_throttled_after_six_requests_per_minute` | Pass |
| TC-AUTH-114 | Link in the verification email works | Unverified, resend done | Follow the action URL from the mail | User verified | High | Functional | `EmailVerificationTest::test_verification_email_link_verifies_the_user` | Pass |
| TC-AUTH-115 | Unverified user is sent to the verification notice from the dashboard | Unverified | GET `/dashboard` | Redirect to `/verify-email` (the route declares `verified` middleware) | High | Access control | Not automated: the application does not have this behaviour (unverified users get 200). Defect D1. | Not run |
| TC-AUTH-116 | Verification email sent on registration | Guest | Register | `VerifyEmail` notification sent | High | Functional | Not automated: the application does not have this behaviour (no notification is sent). Defect D1. | Not run |
| TC-AUTH-117 | Profile page shows "unverified" notice and resend button | Unverified | GET `/profile` | Notice shown | Low | Functional | Not automated: the view condition is never true because `User` does not implement `MustVerifyEmail`. Defect D1. | Not run |

## Password confirmation

| ID | Title | Preconditions | Steps | Expected result | Priority | Type | Automated by | Result |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| TC-AUTH-120 | Confirm-password screen renders | Logged in | GET `/confirm-password` | 200 | Low | Functional | `PasswordConfirmationTest::test_confirm_password_screen_can_be_rendered` | Pass |
| TC-AUTH-121 | Correct password confirms | Logged in | POST correct password | Redirect; no errors | High | Functional | `PasswordConfirmationTest::test_password_can_be_confirmed` | Pass |
| TC-AUTH-122 | Confirmation time recorded, redirect to dashboard | Logged in | POST correct password | Session `auth.password_confirmed_at` = now; redirect `/dashboard` | High | Functional | `PasswordConfirmationTest::test_confirmed_password_records_the_confirmation_time_and_redirects_to_dashboard` | Pass |
| TC-AUTH-123 | Redirect to intended URL after confirming | Intended URL `/profile` in session | POST correct password | Redirect `/profile` | Medium | Functional | `PasswordConfirmationTest::test_confirmed_password_redirects_to_the_intended_url` | Pass |
| TC-AUTH-124 | Wrong password rejected | Logged in | POST wrong password | Errors in session | High | Security | `PasswordConfirmationTest::test_password_is_not_confirmed_with_invalid_password` | Pass |
| TC-AUTH-125 | Wrong password message, no confirmation recorded | Logged in | POST wrong password | "The provided password is incorrect."; no `auth.password_confirmed_at` | High | Security | `PasswordConfirmationTest::test_wrong_password_shows_message_and_does_not_record_confirmation` | Pass |
| TC-AUTH-126 | Missing password rejected | Logged in | POST empty | "The provided password is incorrect."; no confirmation | Medium | Validation | `PasswordConfirmationTest::test_missing_password_is_rejected_and_does_not_record_confirmation` | Pass |
| TC-AUTH-127 | Another user's password does not confirm | Two users | POST other user's password | Rejected; no confirmation | High | Security | `PasswordConfirmationTest::test_another_users_password_does_not_confirm` | Pass |
| TC-AUTH-128 | Sensitive routes require a recent password confirmation | Logged in, no confirmation | Request a route behind `password.confirm` | Redirect to `/confirm-password` | Medium | Access control | Not automated: no route uses the `password.confirm` middleware. Finding F2. | Not run |

## Password update

| ID | Title | Preconditions | Steps | Expected result | Priority | Type | Automated by | Result |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| TC-AUTH-130 | Password can be updated | Logged in | PUT current, new, confirmation from `/profile` | No errors; redirect `/profile`; new hash | High | Functional | `PasswordUpdateTest::test_password_can_be_updated` | Pass |
| TC-AUTH-131 | Status flashed on update | Logged in | PUT valid | Status `password-updated` | Low | Functional | `PasswordUpdateTest::test_successful_update_flashes_password_updated_status` | Pass |
| TC-AUTH-132 | Current password must be correct | Logged in | PUT wrong current password | Error in `updatePassword` bag; redirect `/profile` | High | Security | `PasswordUpdateTest::test_correct_password_must_be_provided_to_update_password` | Pass |
| TC-AUTH-133 | Wrong current password message, password kept | Logged in | PUT wrong current password | "The password is incorrect."; old password still valid | High | Security | `PasswordUpdateTest::test_wrong_current_password_shows_message_and_keeps_the_old_password` | Pass |
| TC-AUTH-134 | Required fields | Logged in | PUT empty | "The current password field is required.", "The password field is required." in `updatePassword` | Medium | Validation | `PasswordUpdateTest::test_empty_payload_is_rejected_with_required_messages` | Pass |
| TC-AUTH-135 | New password min 8 and confirmation | Logged in | PUT 7-character or mismatched new password | Matching message in `updatePassword`; old password kept | High | Validation | `PasswordUpdateTest::test_invalid_new_password_is_rejected_and_old_password_kept` (2 data sets) | Pass |
| TC-AUTH-136 | 8-character new password accepted | Logged in | PUT 8-character password | Saved | Medium | Edge case | `PasswordUpdateTest::test_new_password_of_exactly_8_characters_is_accepted` | Pass |
| TC-AUTH-137 | Only own password changes | Two users | PUT valid as user A | User B's hash unchanged | High | Security | `PasswordUpdateTest::test_update_changes_only_the_authenticated_users_password` | Pass |

## Profile

| ID | Title | Preconditions | Steps | Expected result | Priority | Type | Automated by | Result |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| TC-AUTH-140 | Profile page displays | Logged in | GET `/profile` | 200 | High | Functional | `ProfileTest::test_profile_page_is_displayed` | Pass |
| TC-AUTH-141 | Profile page shows only own data | Two users | GET `/profile` as A | View user is A; A's email shown; B's email absent | High | Security | `ProfileTest::test_profile_page_shows_the_authenticated_users_own_details` | Pass |
| TC-AUTH-142 | Profile page escapes the name | Name contains `<script>` | GET `/profile` | Escaped; raw script absent | High | Security | `ProfileTest::test_profile_page_escapes_the_user_name` | Pass |
| TC-AUTH-143 | Name and email can be updated; changing email clears verification | Logged in, verified | PATCH new name and email | Saved; `email_verified_at` null; redirect `/profile` | High | Functional | `ProfileTest::test_profile_information_can_be_updated` | Pass |
| TC-AUTH-144 | Unchanged email keeps verification | Logged in, verified | PATCH same email | `email_verified_at` kept | Medium | Functional | `ProfileTest::test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged` | Pass |
| TC-AUTH-145 | Status flashed on update | Logged in | PATCH valid | Status `profile-updated` | Low | Functional | `ProfileTest::test_profile_update_flashes_profile_updated_status` | Pass |
| TC-AUTH-146 | Name and email required | Logged in | PATCH empty | Required messages; name unchanged | High | Validation | `ProfileTest::test_profile_update_rejects_empty_payload_with_required_messages` | Pass |
| TC-AUTH-147 | Profile field rules (string, max 255, email format, lower case, too long) | Logged in | PATCH each invalid value | Matching message; name and email unchanged | High | Validation | `ProfileTest::test_profile_update_rejects_invalid_field_and_changes_nothing` (6 data sets) | Pass |
| TC-AUTH-148 | 255-character name accepted | Logged in | PATCH 255-character name | Saved | Low | Edge case | `ProfileTest::test_profile_update_accepts_a_255_character_name` | Pass |
| TC-AUTH-149 | Email of another user rejected | Other user has the email | PATCH that email | "The email has already been taken."; both emails unchanged | High | Validation | `ProfileTest::test_profile_update_rejects_an_email_belonging_to_another_user` | Pass |
| TC-AUTH-150 | Profile update ignores extra attributes (mass assignment) | Logged in, unverified | PATCH plus `email_verified_at`, `password`, `remember_token`, `id` of another user | Only name changes; still unverified; password, token unchanged; other user untouched | High | Security | `ProfileTest::test_profile_update_ignores_attributes_that_are_not_in_the_form` | Pass |
| TC-AUTH-151 | Only own profile changes | Two users | PATCH as A | B unchanged | High | Security | `ProfileTest::test_profile_update_changes_only_the_authenticated_user` | Pass |
| TC-AUTH-152 | Account can be deleted | Logged in | DELETE with correct password | Guest; redirect `/`; user gone | High | Functional | `ProfileTest::test_user_can_delete_their_account` | Pass |
| TC-AUTH-153 | Deletion requires correct password | Logged in | DELETE wrong password | Error in `userDeletion`; user kept | High | Security | `ProfileTest::test_correct_password_must_be_provided_to_delete_account` | Pass |
| TC-AUTH-154 | Deletion password required | Logged in | DELETE empty | "The password field is required." in `userDeletion`; user kept; still logged in | High | Validation | `ProfileTest::test_account_deletion_requires_a_password` | Pass |
| TC-AUTH-155 | Deletion wrong-password message | Logged in | DELETE wrong password | "The password is incorrect." in `userDeletion` | Medium | Validation | `ProfileTest::test_account_deletion_with_wrong_password_shows_message` | Pass |
| TC-AUTH-156 | Deletion removes only own account and invalidates the session | Two users, session data | DELETE correct password | Session data gone; new CSRF token; A deleted; B exists | High | Security | `ProfileTest::test_account_deletion_removes_only_the_authenticated_user_and_invalidates_the_session` | Pass |
| TC-AUTH-157 | Deleted user cannot log in | Account deleted | POST `/login` with old credentials | Generic failure message; guest | High | Security | `ProfileTest::test_deleted_user_cannot_log_in_again` | Pass |

## Cases not automated

| ID | Reason |
| --- | --- |
| TC-AUTH-059 | Session fixation: cannot be observed with the array session driver used in tests. Manual browser check. |
| TC-AUTH-060 | CSRF: Laravel disables CSRF verification while running tests. Manual browser or curl check. |
| TC-AUTH-115, 116, 117 | Email verification is not enforced because `App\Models\User` does not implement `MustVerifyEmail` (defect D1). Automate once the behaviour is decided. |
| TC-AUTH-128 | No route uses `password.confirm`, so there is nothing to test (finding F2). |

## Totals

- Test cases: 125 (119 automated, 2 manual, 4 not automated because the behaviour is absent). Table rows that use data providers count as one case per row.
- Automated runs: 147 in the whole suite (data-provider data sets counted separately), across 12 test classes including the two `ExampleTest` classes. 122 of them are new; 25 existed before.
- Last run, SQLite: 145 passed, 2 failed (TC-AUTH-051, TC-AUTH-076). MySQL 8: 147 passed.
