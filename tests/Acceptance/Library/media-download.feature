Feature:
    Ability to serve the contents of a file of the media library

    Scenario: As a user I can see the contents of a file
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        Given media "logo.png" with id "1111" exists
        When I am logged as "user1@dediez.software"
        When I go to "/es/library/media/1111/show"
        Then the response status should be 200

    Scenario: An unknown file is not served
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        When I am logged as "user1@dediez.software"
        When I go to "/es/library/media/9999/show"
        Then the response status should be 404

    Scenario: A file of another account is not served
        Given account "Minotour" with id "1111" exists
        Given account "Bioscore" with id "2222" exists
        Given user "user1@dediez.software" with role "ROLE_USER" of account "2222" exists
        Given media "logo.png" with id "3333" of account "1111" exists
        When I am logged as "user1@dediez.software"
        When I go to "/es/library/media/3333/show"
        Then the response status should be 403

    Scenario: A file shared with the whole platform is served to any user
        Given account "Minotour" with id "1111" exists
        Given account "Bioscore" with id "2222" exists
        Given user "user1@dediez.software" with role "ROLE_USER" of account "2222" exists
        Given media "manual.png" with id "3333" and visibility "System" of account "1111" exists
        Given media "terms.png" with id "4444" and visibility "Public" of account "1111" exists
        When I am logged as "user1@dediez.software"
        When I go to "/es/library/media/3333/show"
        Then the response status should be 200
        When I go to "/es/library/media/4444/show"
        Then the response status should be 200

    Scenario: An HTML file shared with the whole platform is downloaded instead of being rendered
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        Given media "page.html" with id "1111", mime type "text/html" and visibility "System" exists
        When I am logged as "user1@dediez.software"
        When I go to "/es/library/media/1111/show"
        Then the response status should be 200
        And the response header "Content-Disposition" should contain "attachment"
        And the response header "X-Content-Type-Options" should be "nosniff"
        And the response header "Content-Security-Policy" should contain "sandbox"
