<?php

/*
| The greenlight committee (phase 3, P3-plan.md): the six stages, who decides each, the rules, the
| intake form's keys, the "documents provided" list and the 22-document check-list. Labels are in
| lang/<locale>/greenlight.php and the web locale files; the codes here are stored. Not customisable
| per company in v1 (03-DATA-MODEL §15 Q2). The database's check constraints list the same codes
| (GreenlightSchemaTest keeps them equal).
*/
return [
    // The prototype's GL_STAGES (L6381–L6388), in order.
    'stages' => ['submission', 'initial', 'gutcheck', 'quadrant', 'ready', 'committee'],

    // Who votes at each voting stage: the stage's named approvers, or the company's committee.
    'approver_stages' => ['initial', 'gutcheck'],
    'committee_stages' => ['quadrant', 'committee'],

    // The outcome of a pipeline. `passed` is shown as "Not approved" (Pedram, 2026-11-27).
    'statuses' => ['open', 'greenlit', 'passed'],

    'votes' => ['yes', 'no', 'abstain'],

    // The prototype's GL_QUADS (L6389); `biz` is stored as `business` (03 §8).
    'quadrants' => ['creative', 'finance', 'production', 'business'],
    'scores' => ['strong', 'ok', 'weak'],

    // The intake form (L6071–L6074): Business affairs, then Finance; each a line of text, the text
    // areas longer. Six keys must be filled before the pipeline leaves Submission.
    'intake' => [
        'business' => ['producers', 'coprod', 'director', 'writers', 'dp', 'editor', 'pdesign', 'composer', 'castingdir', 'prodco', 'rights', 'underlying', 'guarantor', 'salesdom', 'salesfor', 'presales', 'genre', 'location', 'prep', 'principal', 'ppdays'],
        'business_text' => ['logline', 'cast', 'tentative', 'flags'],
        'finance' => ['loan', 'budget', 'pctbudget', 'loantype', 'deferments', 'backend', 'salesest'],
        'finance_text' => ['terms'],
        'required' => ['producers', 'director', 'writers', 'prodco', 'genre', 'budget'],
        'line_max' => 500,
        'text_max' => 5000,
    ],

    // "CAP project evaluation · initial requirements" (L6073): the 17 documents provided, in order.
    'documents_provided' => ['script', 'synopsis', 'finance_structure', 'sales_agency', 'chain_of_title', 'cot_payments', 'sales_estimate', 'incorporation', 'producer_director', 'attachments', 'key_cast_crew', 'budget', 'cash_flow', 'production_schedule', 'deferrals', 'presales', 'bond'],

    // The 22-document check-list (GL_CL, L6048–L6069), item_no 1–22 in this order.
    'checklist' => ['intake_form', 'synopsis', 'script', 'finance_structure', 'financing_agreements', 'sales_agency', 'incorporation', 'chain_of_title', 'cot_payments', 'sales_estimates', 'collateral_analysis', 'producer_director', 'key_cast_crew', 'recoupment_schedule', 'budget', 'cash_flow', 'production_schedule', 'deferrals', 'presales', 'bond_company', 'other_documents', 'letter_of_interest'],
    'received' => ['yes', 'no', 'na'],
    'results' => ['pass', 'flag', 'na'],

    'note_max' => 2000,
    'quadrant_note_max' => 5000,
    'quadrant_documents_max' => 20,

    // The decision log's events (P3-plan.md, the state machine).
    'events' => ['submitted', 'approved', 'rejected', 'sent_to_committee', 'needs_dev', 'greenlit', 'reopened', 'reconsidered'],
];
