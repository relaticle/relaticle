<?php

declare(strict_types=1);

return [
    'button' => 'KI',
    'add' => 'KI-Text hinzufügen',
    'instruction' => 'Was soll die KI schreiben?',
    'instruction_placeholder' => 'Ein Satz über die letzte Bestellung',
    'length' => 'Länge',
    'sentence' => 'Ein Satz',
    'paragraph' => 'Ein Absatz',
    'insert' => 'Einfügen',
    'update' => 'Aktualisieren',
    'required' => 'Geben Sie an, was die KI schreiben soll.',
    'hint' => 'Die KI schreibt diesen Text für jede Person, wenn der Schritt fällig wird, aus den Fakten in Ihrem CRM. Eine Person liest ihn, bevor die E-Mail gesendet wird.',
    'cost' => 'Jeder Text verbraucht 1 KI-Credit.',
    'needs_reader' => 'Einen KI-Text muss eine Person lesen, und eine automatische E-Mail liest niemand vor dem Versand. Wählen Sie für diesen Schritt einen Entwurf zur Prüfung oder eine Erinnerung.',
    'unwritten' => 'Die KI schreibt diesen Text, wenn der Schritt fällig wird.',
    'wait' => 'Die KI schreibt den Text dieses Schritts. Er ist in wenigen Minuten fertig.',
    'ai_failed' => 'Die KI konnte den Text dieses Schritts nicht schreiben. Es wurde nichts gesendet, und ein fehlgeschlagener Text verbraucht keinen Credit. Prüfen Sie, ob der Eintrag enthält, worum es in dem Text gehen soll, und prüfen Sie dann erneut. Wenn nichts fehlt, ist vielleicht der KI-Dienst gestört: Versuchen Sie es später noch einmal.',
    'ai_credits' => 'Dieser Arbeitsbereich hat keine KI-Credits mehr, deshalb ist der Text dieses Schritts nicht geschrieben. Es wurde nichts gesendet. Prüfen Sie erneut, sobald wieder Credits da sind.',
    'automatic' => 'Schritt :position enthält einen KI-Text, und eine automatische E-Mail liest niemand vor dem Versand. Verwenden Sie für diesen Schritt einen Entwurf oder eine Erinnerung.',
    'body_only' => 'Schritt :position verwendet einen KI-Text im Betreff oder mit einem Ersatzwert. Ein KI-Text gehört in die Nachricht und hat keinen Ersatzwert.',
    'invalid' => 'Ein KI-Text braucht eine Anweisung mit höchstens 1.000 Zeichen und eine Länge, sentence oder paragraph. Eine E-Mail enthält höchstens :max davon.',
];
