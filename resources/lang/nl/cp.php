<?php

return [

    'description' => 'Duidelijke commitberichten voor de Git-koppeling.',
    'enabled' => 'Ingeschakeld',
    'enabled_instructions' => 'Uitgeschakeld schrijft Statamic zijn eigen commitberichten.',
    'mode' => 'Modus',
    'mode_instructions' => 'Regels bouwt het bericht uit wat er gewijzigd is. AI laat een aanbieder de wijzigingen samenvatten en valt terug op regels als dat mislukt. AI laat opslaan nooit wachten: het draait in de queue of op de commandline. Gebruik zonder worker de deferred-connectie of een geplande statamic:git:commit.',
    'mode_rules' => 'Regels',
    'mode_ai' => 'AI',
    'ai_active' => 'AI is actief.',
    'ai_no_key' => 'AI is niet actief: er is geen API-sleutel voor :provider.',
    'ai_sync' => 'De queue-driver is sync: AI wordt alleen gebruikt voor commits vanaf de commandline, opslaan in het control panel krijgt regels.',
    'ai' => 'AI',
    'privacy' => 'In de AI-modus ontvangt de aanbieder: de lijst met wijzigingen (titels en collectienamen), de namen van de gewijzigde bestanden, een ingekorte diff van de tekstbestanden daartussen en je stijlinstructies. Formulierinzendingen, gebruikers, rollen, groepen, addon-instellingen en namen van auteurs worden nooit verstuurd.',
    'provider' => 'Aanbieder',
    'keys' => 'API-sleutels komen uit je .env-bestand. Gevonden: :keys. Bedrock, openai-compatible en Ollama worden niet gecontroleerd.',
    'no_keys' => 'API-sleutels komen uit je .env-bestand, bijvoorbeeld ANTHROPIC_API_KEY of OPENAI_API_KEY. Geen gevonden. Bedrock, openai-compatible en Ollama worden niet gecontroleerd.',
    'model' => 'Model',
    'model_instructions' => 'Leeg voor het goedkoopste tekstmodel van de aanbieder.',
    'instructions' => 'Stijlinstructies',
    'instructions_instructions' => 'Optioneel, bijvoorbeeld: gebruik Conventional Commits.',

];
