<?php

declare(strict_types=1);

namespace Relaticle\Documentation\Support;

final readonly class SearchStopWords
{
    // Two-letter words are listed rather than excluded by length, because "ai" is a real term here.
    private const array ENGLISH = [
        'about', 'all', 'am', 'an', 'and', 'any', 'are', 'as', 'at', 'be', 'but',
        'by', 'can', 'do', 'does', 'for', 'from', 'get', 'got', 'has', 'have',
        'help', 'here', 'how', 'if', 'in', 'into', 'is', 'it', 'its', 'me', 'my',
        'need', 'no', 'not', 'of', 'on', 'or', 'out', 'own', 'please', 'so',
        'that', 'the', 'them', 'there', 'they', 'this', 'to', 'up', 'use',
        'using', 'want', 'was', 'we', 'what', 'when', 'where', 'which', 'who',
        'why', 'will', 'with', 'would', 'you', 'your',
    ];

    private const array GERMAN = [
        'am', 'an', 'auf', 'aus', 'bei', 'bitte', 'das', 'dem', 'den', 'der', 'des',
        'die', 'du', 'ein', 'eine', 'einem', 'einen', 'einer', 'es', 'für', 'gibt',
        'hat', 'habe', 'haben', 'ich', 'ihnen', 'ihr', 'ihre', 'ihrem', 'ihren', 'ihrer',
        'ihres', 'im', 'in', 'ist', 'kann', 'kein', 'keine', 'können', 'könnte', 'könnten',
        'man', 'mein', 'meine', 'mich', 'mir', 'mit', 'möchte', 'möchten', 'nicht', 'oder',
        'sie', 'sind', 'so',
        'und', 'von', 'wann', 'warum', 'was', 'welche', 'welcher', 'welches', 'werden',
        'wie', 'wir', 'wird', 'wo', 'zu', 'zum', 'zur',
    ];

    private const array SPANISH = [
        'al', 'con', 'cómo', 'como', 'cuál', 'cuándo', 'de', 'del', 'dónde', 'el', 'en',
        'es', 'favor', 'hay', 'la', 'las', 'lo', 'los', 'me', 'mi', 'mis', 'necesito',
        'no', 'para', 'podría', 'podrían', 'por', 'puede', 'pueden', 'puedo', 'qué', 'que',
        'quiero', 'se', 'si', 'son', 'su', 'sus', 'un', 'una', 'unas', 'unos', 'usted',
        'ustedes', 'yo',
    ];

    private const array FRENCH = [
        'au', 'aux', 'avec', 'ce', 'comment', 'dans', 'de', 'des', 'du', 'elle', 'en',
        'est', 'et', 'il', 'je', 'la', 'le', 'les', 'ma', 'me', 'mes', 'mon', 'ne', 'nous',
        'on', 'ou', 'où', 'par', 'pas', 'peut', 'peut-on', 'peux', 'plaît', 'pour',
        'pourquoi', 'pouvez', 'pouvez-vous', 'puis', 'puis-je', 'quand', 'que', 'quel',
        'quelle', 'quelles', 'quels', 'qui', 'quoi', "s'il", 'se', 'sont', 'sur', 'un',
        'une', 'vos', 'votre', 'vous',
    ];

    private const array ITALIAN = [
        'a', 'al', 'alla', 'alle', 'come', 'con', 'cosa', 'da', 'dal', 'dalla', 'del',
        'della', 'delle', 'dei', 'di', 'dove', 'e', 'gli', 'ha', 'hai', 'ho', 'i', 'il',
        'in', 'io', 'la', 'le', 'lo', 'ma', 'mi', 'mio', 'mia', 'nel', 'nella', 'non',
        'o', 'per', 'perché', 'posso', 'può', 'puoi', 'quale', 'quali', 'quando', 'questo',
        'questa', 'se', 'si', 'sono', 'su', 'sul', 'sulla', 'ti', 'tu', 'tuo', 'tua',
        'un', 'una', 'uno', 'voglio',
    ];

    private const array SWEDISH = [
        'alla', 'att', 'av', 'behöver', 'den', 'det', 'detta', 'din', 'dina', 'ditt',
        'du', 'eller', 'en', 'ett', 'finns', 'från', 'för', 'har', 'hur', 'här', 'i',
        'inte', 'jag', 'kan', 'kunna', 'man', 'med', 'men', 'mig', 'min', 'mina', 'mitt',
        'när', 'och', 'om', 'på', 'sig', 'ska', 'skulle', 'som', 'så', 'till', 'utan',
        'vad', 'var', 'vara', 'varför', 'vi', 'vilka', 'vilken', 'vilket', 'vill', 'är',
    ];

    /** @return list<string> */
    public static function for(string $locale): array
    {
        return match ($locale) {
            'de' => self::GERMAN,
            'es' => self::SPANISH,
            'fr' => self::FRENCH,
            'it' => self::ITALIAN,
            'sv' => self::SWEDISH,
            default => self::ENGLISH,
        };
    }
}
