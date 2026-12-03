Feature:
    I want to make sure that the system is allow to access the details of an account

    Scenario: As an admin, I can access to edit accounts
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given account "MyCompany" with id "333" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/accounts/edit/333"
        Then the response status should be 200
        Then I see a form

    Scenario: As normal account I can't edit accounts
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        Given account "MyCompany" with id "333" exists
        When I am logged as "user1@dediez.software"
        When I go to "/es/admin/accounts/edit/333"
        Then the response status should be 403

    Scenario: As an admin, I can grant a new role to an account
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given account "MyCompany" with id "333" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/accounts/edit/333"
        When I submit a form with "name:OtherCompany|active:0|apiTokensEnabled:0" and button "Guardar"
        When I follow redirect
        Then the response status should be 200
        Then I see a text "Cuenta actualizada"

    Scenario: As an admin, I can grant a new role to an account and exit
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given account "MyCompany" with id "333" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/accounts/edit/333"
        When I submit a form with "name:OtherCompany|active:0|apiTokensEnabled:0" and button "Guardar y salir"
        Then I am redirected to "/es/admin/accounts"

    Scenario: As an admin, I can assign a consultant to an account
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given account "MyCompany" with id "333" exists
        Given account "TheConsultant" with id "444" is a consultant
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/accounts/edit/333"
        When I submit a form with "name:MyCompany|active:1|consultantAccountId:444" and button "Guardar"
        When I follow redirect
        Then the response status should be 200
        Then I see a text "Cuenta actualizada"

    Scenario: As an admin, I can unassign the consultant of an account
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given account "TheConsultant" with id "444" is a consultant
        Given account "MyCompany" with id "333" exists
        Given account "333" has consultant "444"
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/accounts/edit/333"
        When I submit a form with "name:MyCompany|active:1|consultantAccountId:" and button "Guardar"
        When I follow redirect
        Then the response status should be 200
        Then I see a text "Cuenta actualizada"

    Scenario: As an admin, I see a form error when marking as consultant an account that keeps its consultant
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given account "TheConsultant" with id "444" is a consultant
        Given account "MyCompany" with id "333" exists
        Given account "333" has consultant "444"
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/accounts/edit/333"
        When I submit a form with "name:MyCompany|active:1|type:Consultant|consultantAccountId:444" and button "Guardar y salir"
        Then the response status should be 200
        Then I see a text "Una cuenta marcada como consultora no puede tener una consultora asignada."

    Scenario: As an admin, I see a form error when unmarking a consultant that has assigned accounts
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given account "TheConsultant" with id "444" is a consultant
        Given account "MyCompany" with id "333" exists
        Given account "333" has consultant "444"
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/accounts/edit/444"
        When I submit a form with "name:TheConsultant|active:1|type:Standard" and button "Guardar"
        Then the response status should be 200
        Then I see a text "No puedes cambiar el tipo de esta cuenta porque es consultora y tiene cuentas asignadas."

    Scenario: As an admin, I see the form error translated when unmarking a consultant that has assigned accounts in English
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given account "TheConsultant" with id "444" is a consultant
        Given account "MyCompany" with id "333" exists
        Given account "333" has consultant "444"
        When I am logged as "admin@dediez.software"
        When I go to "/en/admin/accounts/edit/444"
        When I submit a form with "name:TheConsultant|active:1|type:Standard" and button "Save"
        Then the response status should be 200
        Then I see a text "You cannot change the type of this account because it is a consultancy with assigned accounts."

    Scenario: As an admin, I can mark as consultant an account releasing its own consultant
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given account "TheConsultant" with id "444" is a consultant
        Given account "MyCompany" with id "333" exists
        Given account "333" has consultant "444"
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/accounts/edit/333"
        When I submit a form with "name:MyCompany|active:1|type:Consultant|consultantAccountId:" and button "Guardar y salir"
        Then I am redirected to "/es/admin/accounts"

    Scenario: As an admin, I can see the event log after changing the type of an account
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given account "MyCompany" with id "333" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/accounts/edit/333"
        When I submit a form with "name:MyCompany|active:1|type:Consultant" and button "Guardar y salir"
        Then I am redirected to "/es/admin/accounts"
        When I go to "/es/admin/events"
        Then the response status should be 200

    Scenario: As an admin, I can allow api tokens for an account
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given account "MyCompany" with id "333" exists
        Given user "user1@dediez.software" with role "ROLE_USER" of account "333" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/accounts/edit/333"
        Then I see a text "Permitir tokens de API"
        When I submit a form with "name:MyCompany|active:1|apiTokensEnabled:1" and button "Guardar y salir"
        Then I am redirected to "/es/admin/accounts"
        When I am logged as "user1@dediez.software"
        When I go to "/es/profile/api-tokens"
        Then the response status should be 200
