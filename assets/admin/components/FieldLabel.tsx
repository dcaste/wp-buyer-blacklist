export function FieldLabel( {
	children,
	className,
	htmlFor,
}: {
	children: React.ReactNode;
	className?: string;
	htmlFor: string;
} ) {
	return (
		<label className={ className } htmlFor={ htmlFor }>
			{ children }
		</label>
	);
}
