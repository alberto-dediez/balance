Feature:
    I want to make sure that the system is allow to open the link of my notifications directly

    Scenario: Opening a notification goes to its link and marks it as read
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        Given notification with id "11111111-1111-1111-1111-111111111111" for user "user1@dediez.software" linking to "/health-check" exists
        When I am logged as "user1@dediez.software"
        When I go to "/es/notifications/11111111-1111-1111-1111-111111111111/open" with csrf token "mark_as_read"
        Then the response redirects to "/health-check"
        Then notification with id "11111111-1111-1111-1111-111111111111" is read

    Scenario: Opening a notification without link redirects to its detail
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        Given notification with id "11111111-1111-1111-1111-111111111111" for user "user1@dediez.software" exists
        When I am logged as "user1@dediez.software"
        When I go to "/es/notifications/11111111-1111-1111-1111-111111111111/open" with csrf token "mark_as_read"
        Then the response redirects to "/es/notifications/11111111-1111-1111-1111-111111111111"
        Then notification with id "11111111-1111-1111-1111-111111111111" is read

    Scenario: A link to another domain is not followed
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        Given notification with id "11111111-1111-1111-1111-111111111111" for user "user1@dediez.software" linking to "https://example.com/x" exists
        When I am logged as "user1@dediez.software"
        When I go to "/es/notifications/11111111-1111-1111-1111-111111111111/open" with csrf token "mark_as_read"
        Then the response redirects to "/es/notifications/11111111-1111-1111-1111-111111111111"

    Scenario: Opening a notification without csrf token is forbidden
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        Given notification with id "11111111-1111-1111-1111-111111111111" for user "user1@dediez.software" linking to "/health-check" exists
        When I am logged as "user1@dediez.software"
        When I go to "/es/notifications/11111111-1111-1111-1111-111111111111/open"
        Then the response status should be 403
        Then notification with id "11111111-1111-1111-1111-111111111111" is not read

    Scenario: As a different user I cannot open another user's notification
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        Given user "user2@dediez.software" with role "ROLE_USER" exists
        Given notification with id "11111111-1111-1111-1111-111111111111" for user "user1@dediez.software" linking to "/health-check" exists
        When I am logged as "user2@dediez.software"
        When I go to "/es/notifications/11111111-1111-1111-1111-111111111111/open" with csrf token "mark_as_read"
        Then the response status should be 403
        Then notification with id "11111111-1111-1111-1111-111111111111" is not read

    Scenario: As an admin opening another user's notification goes to its link without marking it as read
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given notification with id "11111111-1111-1111-1111-111111111111" for user "user1@dediez.software" linking to "/health-check" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/notifications/11111111-1111-1111-1111-111111111111/open" with csrf token "mark_as_read"
        Then the response redirects to "/health-check"
        Then notification with id "11111111-1111-1111-1111-111111111111" is not read

    Scenario: Opening an unknown notification returns not found
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        When I am logged as "user1@dediez.software"
        When I go to "/es/notifications/99999999-9999-9999-9999-999999999999/open" with csrf token "mark_as_read"
        Then the response status should be 404

    Scenario: Opening an already read notification still goes to its link
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        Given notification with id "11111111-1111-1111-1111-111111111111" for user "user1@dediez.software" linking to "/health-check" exists
        When I am logged as "user1@dediez.software"
        When I go to "/es/notifications/11111111-1111-1111-1111-111111111111/open" with csrf token "mark_as_read"
        Then the response redirects to "/health-check"
        When I go to "/es/notifications/11111111-1111-1111-1111-111111111111/open" with csrf token "mark_as_read"
        Then the response redirects to "/health-check"
        Then notification with id "11111111-1111-1111-1111-111111111111" is read
