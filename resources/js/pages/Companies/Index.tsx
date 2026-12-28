import { Head } from '@inertiajs/react';
import { PageHeading } from '../../components/PageHeading';

type Company = { id: string; name: string };
type Paginated<Row> = { data: Row[]; meta: { total: number; current_page: number; last_page: number; per_page: number } };

export default function Index({ companies }: { companies: Paginated<Company> }) {
    return (
        <>
            <Head title="Companies" />
            <PageHeading>Companies</PageHeading>
            <p>{companies.meta.total} companies</p>
            <ul>
                {companies.data.map((company) => (
                    <li key={company.id}>{company.name}</li>
                ))}
            </ul>
        </>
    );
}
