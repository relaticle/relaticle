import { Link, type InertiaLinkProps } from '@inertiajs/react';
import type { ComponentProps } from 'react';
import { isReactPage, useFrame } from '../../lib/frame';

export function FrameLink({ href, ...link }: Omit<ComponentProps<'a'>, 'href'> & { href: string }) {
    const { companiesUrl } = useFrame();

    return isReactPage(href, companiesUrl) ? <Link href={href} {...(link as Omit<InertiaLinkProps, 'href'>)} /> : <a href={href} {...link} />;
}
