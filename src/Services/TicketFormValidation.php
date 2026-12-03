<?php

declare(strict_types=1);

namespace Hwkdo\IntranetAppTickets\Services;

use Carbon\Carbon;
use Hwkdo\IntranetAppTickets\Enums\TicketFormType;
use Hwkdo\IntranetAppTickets\Rules\ValidTicketAttachment;
use Illuminate\Validation\Rule;

class TicketFormValidation
{
    /**
     * @var list<string>
     */
    public const DRUCK_BINDEN = [
        'Gebunden',
        'Gelocht',
        'Geheftet',
        'Geheftet+Gelocht',
        'OhneWeiterverarbeitung',
    ];

    /**
     * @var array<string, string>
     */
    public const DRUCK_SORTIEREN_LABELS = [
        'Sortiert' => 'Sortiert (abc,abc,abc)',
        'Stapeln' => 'Stapeln (aaa,bbb,ccc)',
    ];

    /**
     * @var list<string>
     */
    public const DRUCK_SEITEN = [
        'Einseitig',
        'Beidseitig',
    ];

    /**
     * @var list<string>
     */
    public const DRUCK_FARBEN = [
        'Schwarz/Weiss',
        'Farbig',
    ];

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function filterFormData(TicketFormType $form, array $data): array
    {
        if ($form === TicketFormType::ItGestuetztePruefung) {
            $data = $this->normalizePersonalisiertePruefungsbenutzer($data);
            $data = $this->combineOptionalDateTimes($data);
            $data = $this->normalizePruefungstermine($data);
        }

        return collect($data)
            ->only($this->persistedFieldKeys($form, $data))
            ->reject(fn (mixed $value): bool => $value === null || $value === '')
            ->all();
    }

    /**
     * @return list<string>
     */
    public function persistedFieldKeys(TicketFormType $form, array $data = []): array
    {
        return match ($form) {
            TicketFormType::ItSupport,
            TicketFormType::Hausmeisterservice,
            TicketFormType::Moodle => [
                'betreff',
                'inhalt',
                'on_behalf_of_user_id',
            ],
            TicketFormType::Webchange => [
                'betreff',
                'auswahl',
                'url',
                'inhalt',
                'abgestimmt_mit',
            ],
            TicketFormType::Marketing => [
                'betreff',
                'art',
                'geschaeftsbereich',
                'fachbereich',
                'auswahl',
                'inhalt',
                'datum',
                'bemerkung',
                'abgestimmt_mit',
                'jahresplanung',
            ],
            TicketFormType::Druckauftrag => [
                'betreff',
                'meisterbrief',
                'inhalt',
                'datum',
                'Druckanzahl',
                'druckseitig',
                'farbe',
                'binden',
                'sortieren',
            ],
            TicketFormType::Vertragsmanagement => [
                'betreff',
                'vertragstyp',
                'betreff2',
                'ablagebezeichnung',
                'inhalt',
            ],
            TicketFormType::Zollauktion => [
                'betreff',
                'anzahl',
                'inhalt',
                'etikettennummer',
                'foerderung',
                'mingebot',
                'kostenstellen',
                'Hersteller',
                'ArtTypBez',
                'Inventurnummer',
                'Baujahr',
                'Gewicht',
                'Masse',
                'Techdata',
                'cekenn',
                'wartung',
                'wartung_date',
                'standort',
                'ansprechpartner',
            ],
            TicketFormType::ItGestuetztePruefung => array_values(array_filter([
                'betreff',
                'pruefung_id',
                $this->isMultiPruefung($data) ? 'pruefungstermine' : 'pruefungstermin_id',
                $this->isMultiPruefung($data) ? null : 'raeume',
                $this->isMultiPruefung($data) ? null : 'anzahl_teilnehmer',
                'datum',
                'gewerk',
                'ansprechpartner',
                'verwendete_anwendungen',
                'weitere_wichtige_informationen',
                'personalisierte_pruefungsbenutzer',
                'sperre_pruefungsbenutzer_ab',
                'loeschung_pruefungsbenutzer_ab',
            ])),
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function rulesFor(
        TicketFormType $form,
        bool $meisterbrief = false,
        bool $multiPruefung = false,
        bool $personalisiertePruefungsbenutzer = false,
    ): array {
        return match ($form) {
            TicketFormType::ItSupport,
            TicketFormType::Hausmeisterservice,
            TicketFormType::Moodle => array_merge([
                'betreff' => ['required', 'string', 'max:150'],
                'inhalt' => ['required', 'string', 'max:3000'],
                'on_behalf_of_user_id' => ['required', 'integer', 'exists:users,id'],
            ], $this->attachmentRules()),
            TicketFormType::Webchange => array_merge([
                'betreff' => ['required', 'string', 'max:150'],
                'auswahl' => ['required', 'string', 'max:100'],
                'url' => ['required', 'url', 'max:150'],
                'inhalt' => ['required', 'string', 'max:3000'],
                'abgestimmt_mit' => ['required', 'integer', 'exists:users,id'],
            ], $this->attachmentRules()),
            TicketFormType::Marketing => array_merge([
                'betreff' => ['required', 'string', 'max:100'],
                'art' => ['required', 'string', 'max:100'],
                'geschaeftsbereich' => ['required', 'integer', 'exists:gvps,id'],
                'fachbereich' => ['required', 'string', 'max:255'],
                'auswahl' => ['required', 'string', 'max:100'],
                'inhalt' => ['required', 'string', 'max:3000'],
                'datum' => ['required', 'date', 'after_or_equal:'.now()->addWeeks(12)->toDateString()],
                'bemerkung' => ['nullable', 'string', 'max:200'],
                'abgestimmt_mit' => ['required', 'integer', 'exists:users,id'],
                'jahresplanung' => ['required', Rule::in(['Ja', 'Nein'])],
            ], $this->attachmentRules()),
            TicketFormType::Druckauftrag => $this->druckRules($meisterbrief),
            TicketFormType::Vertragsmanagement => array_merge([
                'betreff' => ['required', 'string', 'max:100'],
                'vertragstyp' => ['nullable', 'string', 'max:100'],
                'betreff2' => ['required', 'string', 'max:150'],
                'ablagebezeichnung' => ['required', 'string', 'max:200'],
                'inhalt' => ['required', 'string', 'max:3000'],
            ], $this->attachmentRules(required: true)),
            TicketFormType::Zollauktion => array_merge([
                'betreff' => ['required', 'string', 'max:150'],
                'anzahl' => ['required', 'integer', 'min:1'],
                'inhalt' => ['required', 'string', 'max:3000'],
                'etikettennummer' => ['required', 'string', 'max:150'],
                'foerderung' => ['required', 'string', 'max:100'],
                'mingebot' => ['required', 'numeric', 'min:1'],
                'kostenstellen' => ['required', 'string', 'max:255'],
                'Hersteller' => ['required', 'string', 'max:255'],
                'ArtTypBez' => ['required', 'string', 'max:255'],
                'Inventurnummer' => ['required', 'string', 'max:255'],
                'Baujahr' => ['required', 'string', 'max:255'],
                'Gewicht' => ['required', 'string', 'max:255'],
                'Masse' => ['required', 'string', 'max:255'],
                'Techdata' => ['required', 'string', 'max:255'],
                'cekenn' => ['nullable', 'boolean'],
                'wartung' => ['nullable', 'boolean'],
                'wartung_date' => ['nullable', 'date'],
                'standort' => ['required', 'integer', 'exists:standorts,id'],
                'ansprechpartner' => ['required', 'integer', 'exists:users,id'],
            ], $this->attachmentRules()),
            TicketFormType::ItGestuetztePruefung => array_merge(
                $multiPruefung
                    ? [
                        'betreff' => ['required', 'string', 'max:200'],
                        'pruefung_id' => ['required', 'integer'],
                        'pruefungstermine' => ['required', 'array', 'min:2'],
                        'pruefungstermine.*.pruefungstermin_id' => ['required', 'integer'],
                        'pruefungstermine.*.raeume' => ['required', 'string', 'max:500'],
                        'pruefungstermine.*.anzahl_teilnehmer' => ['required', 'integer', 'min:0'],
                        'datum' => ['required', 'date'],
                        'gewerk' => ['required', 'string', 'max:500'],
                        'ansprechpartner' => ['required', 'string', 'max:500'],
                        'verwendete_anwendungen' => ['required', 'string', 'max:3000'],
                        'weitere_wichtige_informationen' => ['nullable', 'string', 'max:3000'],
                        'personalisierte_pruefungsbenutzer' => ['required', Rule::in(['Ja', 'Nein'])],
                    ]
                    : [
                        'betreff' => ['required', 'string', 'max:200'],
                        'pruefungstermin_id' => ['required', 'integer'],
                        'pruefung_id' => ['required', 'integer'],
                        'datum' => ['required', 'date'],
                        'gewerk' => ['required', 'string', 'max:500'],
                        'raeume' => ['required', 'string', 'max:500'],
                        'anzahl_teilnehmer' => ['required', 'integer', 'min:0'],
                        'ansprechpartner' => ['required', 'string', 'max:500'],
                        'verwendete_anwendungen' => ['required', 'string', 'max:3000'],
                        'weitere_wichtige_informationen' => ['nullable', 'string', 'max:3000'],
                        'personalisierte_pruefungsbenutzer' => ['required', Rule::in(['Ja', 'Nein'])],
                    ],
                $personalisiertePruefungsbenutzer
                    ? [
                        'sperre_pruefungsbenutzer_ab_datum' => ['required', 'date'],
                        'sperre_pruefungsbenutzer_ab_uhrzeit' => ['required', 'date_format:H:i'],
                        'loeschung_pruefungsbenutzer_ab_datum' => ['required', 'date'],
                        'loeschung_pruefungsbenutzer_ab_uhrzeit' => ['required', 'date_format:H:i'],
                    ]
                    : [
                        'sperre_pruefungsbenutzer_ab_datum' => ['nullable'],
                        'sperre_pruefungsbenutzer_ab_uhrzeit' => ['nullable'],
                        'loeschung_pruefungsbenutzer_ab_datum' => ['nullable'],
                        'loeschung_pruefungsbenutzer_ab_uhrzeit' => ['nullable'],
                    ],
            ),
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizePruefungstermine(array $data): array
    {
        if (! isset($data['pruefungstermine']) || ! is_array($data['pruefungstermine'])) {
            return $data;
        }

        $termine = collect($data['pruefungstermine'])
            ->filter(fn (mixed $termin): bool => is_array($termin))
            ->map(fn (array $termin): array => [
                'pruefungstermin_id' => isset($termin['pruefungstermin_id']) ? (int) $termin['pruefungstermin_id'] : null,
                'raeume' => isset($termin['raeume']) ? (string) $termin['raeume'] : '',
                'anzahl_teilnehmer' => isset($termin['anzahl_teilnehmer']) ? (int) $termin['anzahl_teilnehmer'] : null,
            ])
            ->values()
            ->all();

        if (count($termine) > 1) {
            $data['pruefungstermine'] = $termine;
            unset($data['pruefungstermin_id'], $data['raeume'], $data['anzahl_teilnehmer']);
        } else {
            unset($data['pruefungstermine']);
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function isMultiPruefung(array $data): bool
    {
        return isset($data['pruefungstermine'])
            && is_array($data['pruefungstermine'])
            && count($data['pruefungstermine']) > 1;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizePersonalisiertePruefungsbenutzer(array $data): array
    {
        $value = $data['personalisierte_pruefungsbenutzer'] ?? 'Nein';
        $data['personalisierte_pruefungsbenutzer'] = $value === 'Ja' ? 'Ja' : 'Nein';

        if ($data['personalisierte_pruefungsbenutzer'] !== 'Ja') {
            unset(
                $data['sperre_pruefungsbenutzer_ab'],
                $data['sperre_pruefungsbenutzer_ab_datum'],
                $data['sperre_pruefungsbenutzer_ab_uhrzeit'],
                $data['loeschung_pruefungsbenutzer_ab'],
                $data['loeschung_pruefungsbenutzer_ab_datum'],
                $data['loeschung_pruefungsbenutzer_ab_uhrzeit'],
            );
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function combineOptionalDateTimes(array $data): array
    {
        if (($data['personalisierte_pruefungsbenutzer'] ?? 'Nein') !== 'Ja') {
            unset(
                $data['sperre_pruefungsbenutzer_ab_datum'],
                $data['sperre_pruefungsbenutzer_ab_uhrzeit'],
                $data['loeschung_pruefungsbenutzer_ab_datum'],
                $data['loeschung_pruefungsbenutzer_ab_uhrzeit'],
            );

            return $data;
        }

        foreach (['sperre_pruefungsbenutzer_ab', 'loeschung_pruefungsbenutzer_ab'] as $key) {
            $date = $data[$key.'_datum'] ?? null;
            $time = $data[$key.'_uhrzeit'] ?? null;

            if (is_string($date) && $date !== '' && is_string($time) && $time !== '') {
                $data[$key] = Carbon::parse($date.' '.$time)->format('Y-m-d H:i');
            }

            unset($data[$key.'_datum'], $data[$key.'_uhrzeit']);
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function attachmentRules(bool $required = false): array
    {
        return [
            'attachments' => array_filter([
                $required ? 'required' : 'nullable',
                'array',
                $required ? 'min:1' : null,
            ]),
            'attachments.*' => ['nullable', new ValidTicketAttachment],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function druckRules(bool $meisterbrief): array
    {
        $rules = [
            'betreff' => ['required', 'string', 'max:150'],
            'meisterbrief' => ['nullable', 'boolean'],
            'inhalt' => ['required', 'string', 'max:3000'],
        ];

        if (! $meisterbrief) {
            $rules['Druckanzahl'] = ['required', 'integer', 'min:1'];
        }

        $rules['datum'] = ['required', 'date', 'after_or_equal:'.now()->toDateString()];

        if (! $meisterbrief) {
            $rules['druckseitig'] = ['required', 'string', Rule::in(self::DRUCK_SEITEN)];
            $rules['farbe'] = ['required', 'string', Rule::in(self::DRUCK_FARBEN)];
        }

        $rules['binden'] = ['nullable', 'string', Rule::in(self::DRUCK_BINDEN)];
        $rules['sortieren'] = ['nullable', 'string', Rule::in(array_keys(self::DRUCK_SORTIEREN_LABELS))];

        return array_merge($rules, $this->attachmentRules());
    }
}
