{{-- Shown in the "Import CSV" window: what a valid file looks like. --}}
<div style="display:grid;gap:.6rem;font-size:.875rem">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:.75rem;flex-wrap:wrap">
        <strong>Example file</strong>
        <a href="{{ asset('samples/watnexus-contacts-sample.csv') }}" download
           style="display:inline-flex;align-items:center;gap:.35rem;font-weight:600;color:rgb(var(--primary-600, 22 163 74));text-decoration:underline">
            <x-filament::icon icon="heroicon-o-arrow-down-tray" style="width:1rem;height:1rem" />
            Download sample CSV
        </a>
    </div>
    <div style="overflow-x:auto;border:1px solid rgba(127,127,127,.25);border-radius:.5rem">
        <table style="width:100%;border-collapse:collapse;font-family:ui-monospace,monospace;font-size:.8rem">
            <thead>
                <tr style="background:rgba(127,127,127,.08)">
                    <th style="text-align:left;padding:.4rem .6rem">phone</th>
                    <th style="text-align:left;padding:.4rem .6rem">name</th>
                    <th style="text-align:left;padding:.4rem .6rem">email</th>
                </tr>
            </thead>
            <tbody>
                <tr><td style="padding:.35rem .6rem">254712345678</td><td style="padding:.35rem .6rem">Amina Wanjiru</td><td style="padding:.35rem .6rem">amina@example.com</td></tr>
                <tr><td style="padding:.35rem .6rem">+254 733 912 450</td><td style="padding:.35rem .6rem">Brian Otieno</td><td style="padding:.35rem .6rem"></td></tr>
                <tr><td style="padding:.35rem .6rem">0701334870</td><td style="padding:.35rem .6rem">Grace Mwangi</td><td style="padding:.35rem .6rem">grace@example.com</td></tr>
            </tbody>
        </table>
    </div>
    <ul style="margin:0;padding-left:1.1rem;opacity:.85;display:grid;gap:.2rem">
        <li>The first row holds the column names. "mobile", "whatsapp" or "phone number" also work for the phone column, and "full name" for the name.</li>
        <li>Numbers can include the country code (254…, +254…) or be local (07…); local numbers use the country you pick below.</li>
        <li>Save from Excel or Google Sheets as <em>CSV (comma-separated)</em>. Semicolons are fine too.</li>
    </ul>
</div>
