export type Trap = { name: string; validFrom: string; time: string };

// A bot fills every field. Nobody else sees this one.
export const Honeypot = ({ trap: { name, validFrom, time } }: { trap: Trap }) => (
    <div className="hidden" aria-hidden="true">
        <input type="text" name={name} defaultValue="" autoComplete="nope" tabIndex={-1} />
        <input type="text" name={validFrom} defaultValue={time} autoComplete="off" tabIndex={-1} />
    </div>
);
