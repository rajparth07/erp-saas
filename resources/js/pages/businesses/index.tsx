import { Head, Link } from '@inertiajs/react';
import { Building2, ChevronRight } from 'lucide-react';
import Heading from '@/components/heading';

type Business = { name: string; slug: string; url: string };

export default function Businesses({ businesses }: { businesses: Business[] }) {
    return (
        <>
            <Head title="Businesses" />
            <div className="mx-auto flex w-full max-w-2xl flex-1 flex-col gap-6 p-4 md:p-6">
                <Heading
                    title="Choose a business"
                    description="Businesses you're an active member of"
                />

                {businesses.length === 0 ? (
                    <div className="rounded-xl border border-dashed p-8 text-sm text-muted-foreground">
                        You aren't a member of any active business. Ask a
                        business owner to invite you, or check your email for an
                        invitation.
                    </div>
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {businesses.map((business) => (
                            <li key={business.slug}>
                                <Link
                                    href={business.url}
                                    className="flex items-center gap-3 p-4 transition-colors hover:bg-muted/50"
                                >
                                    <Building2 className="size-5 text-muted-foreground" />
                                    <span className="flex-1">
                                        <span className="block font-medium">
                                            {business.name}
                                        </span>
                                        <span className="block text-xs text-muted-foreground">
                                            /{business.slug}
                                        </span>
                                    </span>
                                    <ChevronRight className="size-4 text-muted-foreground" />
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}
