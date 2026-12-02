Feature:
    Ability to edit the details of a file of the media library

    Scenario: As an admin I can access the edit form
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given media "logo.png" with id "1111" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/library/media/edit/1111"
        Then the response status should be 200
        Then I see a form

    Scenario: As an admin I can edit the details of a file
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given media "logo.png" with id "1111" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/library/media/edit/1111"
        When I submit a form with "name:Logotipo corporativo|alternativeText:Logotipo" and button "Guardar y salir"
        When I follow redirect
        Then the response status should be 200
        Then I see a text "Logotipo corporativo"

    Scenario: An unknown file cannot be edited
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/library/media/edit/9999"
        Then the response status should be 404

    Scenario: I can change the visibility of a file
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given media "logo.png" with id "1111" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/library/media/edit/1111"
        Then I see a text "Visibilidad"
        When I submit a form with "name:logo.png|visibility:Public" and button "Guardar y salir"
        When I follow redirect
        Then the response status should be 200
        When I go to "/es/library/media/edit/1111"
        Then I see a text "Enlace público"

    Scenario: A regular user also decides the visibility of a file
        Given account "Minotour" with id "4444" exists
        Given user "user1@dediez.software" with role "ROLE_USER" of account "4444" exists
        Given media "logo.png" with id "1111" of account "4444" uploaded by "user1@dediez.software" exists
        When I am logged as "user1@dediez.software"
        When I go to "/es/library/media/edit/1111"
        Then the response status should be 200
        Then I see a text "Visibilidad"

    Scenario: Only an admin shares a file with the other accounts
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given media "logo.png" with id "1111" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/library/media/edit/1111"
        Then I see a text "Compartir en la biblioteca"
        When I submit a form with "name:logo.png|shared:1" and button "Guardar y salir"
        When I follow redirect
        Then the response status should be 200
        Then the file "logo.png" is shared in the library
        Then the file "logo.png" has the visibility "System"

    Scenario: A regular user cannot share a file with the other accounts
        Given account "Minotour" with id "4444" exists
        Given user "user1@dediez.software" with role "ROLE_USER" of account "4444" exists
        Given media "logo.png" with id "1111" of account "4444" uploaded by "user1@dediez.software" exists
        When I am logged as "user1@dediez.software"
        When I go to "/es/library/media/edit/1111"
        Then the response status should be 200
        Then I do not see a text "Compartir en la biblioteca"

    Scenario: A user cannot open the edit form of a file of another account
        Given account "Minotour" with id "1111" exists
        Given account "Bioscore" with id "2222" exists
        Given user "owner@dediez.software" with role "ROLE_OWNER" of account "2222" exists
        Given media "logo.png" with id "3333" of account "1111" exists
        When I am logged as "owner@dediez.software"
        When I go to "/es/library/media/edit/3333"
        Then the response status should be 403

    Scenario: A user cannot open the edit form of a file uploaded by someone else
        Given account "Minotour" with id "1111" exists
        Given user "uploader@dediez.software" with role "ROLE_USER" of account "1111" exists
        Given user "user1@dediez.software" with role "ROLE_USER" of account "1111" exists
        Given media "logo.png" with id "3333" of account "1111" uploaded by "uploader@dediez.software" exists
        When I am logged as "user1@dediez.software"
        When I go to "/es/library/media/edit/3333"
        Then the response status should be 403
        When I am logged as "uploader@dediez.software"
        When I go to "/es/library/media/edit/3333"
        Then the response status should be 200
        Then I see a form
