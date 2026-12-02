Feature:
    Changing the password closes the other open sessions of the user

    Scenario: An open session is closed when the password is changed elsewhere
        Given user "user@dediez.software" with role "ROLE_USER" exists
        When I sign in with "user@dediez.software" and "apassword"
        When I go to "/es/profile"
        Then the response status should be 200
        Given the password of "user@dediez.software" is changed to "anewpassword"
        Then going to "/es/profile" redirects to "/es/login"

    Scenario: The user who changes the password keeps the session open
        Given user "user@dediez.software" with role "ROLE_USER" exists
        When I sign in with "user@dediez.software" and "apassword"
        When I go to "/es/profile/change-password"
        When I submit a form with "oldPassword:apassword|[password][first]:anewpassword|[password][second]:anewpassword" and button "Guardar"
        Then I see a text "La contraseña se ha actualizado correctamente"
        When I go to "/es/profile"
        Then the response status should be 200
