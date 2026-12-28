import type { ReactNode } from 'react';

type Props = { icon: ReactNode; heading: string; description: string; className?: string; role?: 'alert'; children?: ReactNode };

export function EmptyState({ icon, heading, description, className = '', role, children }: Props) {
    return (
        <div className={`fi-ta-empty-state ${className}`} role={role}>
            <div className="fi-ta-empty-state-content">
                <div className="fi-ta-empty-state-icon-bg">{icon}</div>
                <h2 className="fi-ta-empty-state-heading">{heading}</h2>
                <p className="fi-ta-empty-state-description">{description}</p>
                {children && <div className="fi-ta-actions fi-align-center">{children}</div>}
            </div>
        </div>
    );
}
