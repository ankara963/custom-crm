import { Head, useForm } from '@inertiajs/react';
import { ArrowRight, Eye, EyeOff } from 'lucide-react';
import { useRef, useState } from 'react';
import { Avatar, DemoTag, Logo, FormErrors } from '@/Components/Common';

export default function Login() {
    const form = useForm({ email: '', password: '' });
    const [visible, setVisible] = useState(false);
    const password = useRef();
    function submit(e) {
        e.preventDefault();
        form.post('/login', { onFinish: () => form.reset('password') });
    }
    return (
        <main className="grid min-h-dvh bg-white lg:grid-cols-2">
            <Head title="Sign in" />
            <section className="flex flex-col p-6 sm:p-10">
                <header className="flex items-center justify-between gap-4">
                    <Logo className="w-58 sm:w-66" />
                    <DemoTag />
                </header>
                <div className="mx-auto my-auto w-full max-w-[372px] py-14">
                    <h1 className="text-[32px] font-semibold tracking-[-.045em]">Welcome back</h1>
                    <p className="mt-1 text-[15px] text-muted">Sign in to your Leviosa workspace.</p>
                    <form onSubmit={submit} className="mt-8 space-y-5">
                        <div>
                            <label className="label" htmlFor="email">
                                Work email
                            </label>
                            <input
                                id="email"
                                autoComplete="username"
                                type="email"
                                required
                                className="field min-h-11"
                                value={form.data.email}
                                onChange={(e) => form.setData('email', e.target.value)}
                                placeholder="name@example.test"
                            />
                        </div>
                        <div>
                            <label className="label" htmlFor="password">
                                Password
                            </label>
                            <div className="relative">
                                <input
                                    id="password"
                                    ref={password}
                                    autoComplete="current-password"
                                    required
                                    className="field min-h-11 pr-12"
                                    type={visible ? 'text' : 'password'}
                                    value={form.data.password}
                                    onChange={(e) => form.setData('password', e.target.value)}
                                />
                                <button
                                    type="button"
                                    className="icon-btn absolute top-1 right-1"
                                    aria-label={visible ? 'Hide password' : 'Show password'}
                                    onClick={() => setVisible(!visible)}
                                >
                                    {visible ? <EyeOff size={17} /> : <Eye size={17} />}
                                </button>
                            </div>
                        </div>
                        <FormErrors errors={form.errors} />
                        <button
                            disabled={form.processing}
                            className="btn btn-primary min-h-11 w-full text-sm"
                        >
                            {form.processing ? 'Signing in…' : 'Sign in'}
                            <ArrowRight size={16} />
                        </button>
                    </form>
                    <div className="mt-9 border-t pt-5">
                        <h2 className="mb-3 text-[13px] font-medium text-muted">Fill in a demo email</h2>
                        <div className="flex gap-3">
                            {[
                                ['Sam', 'Employee'],
                                ['Alex', 'Admin'],
                            ].map(([name, role]) => (
                                <button
                                    key={name}
                                    type="button"
                                    onClick={() => {
                                        form.clearErrors();
                                        form.setData({
                                            email: name.toLowerCase() + '@example.test',
                                            password: '',
                                        });
                                        password.current.focus();
                                    }}
                                    className="btn min-h-14 flex-1 justify-start gap-2.5 text-left"
                                >
                                    <Avatar name={name} />
                                    <span>
                                        {name}
                                        <small className="block text-xs font-normal text-muted">{role}</small>
                                    </span>
                                </button>
                            ))}
                        </div>
                        <p className="mt-3 text-xs leading-5 text-muted">
                            Use the password set locally for that account.
                        </p>
                    </div>
                </div>
            </section>
            <aside className="relative m-4 ml-0 hidden overflow-hidden rounded-2xl bg-horizon lg:block">
                <div className="absolute top-[18%] left-[10%] text-navy">
                    <div className="text-xs font-semibold tracking-[.16em] uppercase">Leviosa Boost CRM</div>
                    <p className="mt-6 text-[clamp(38px,4.2vw,72px)] leading-[1.06] font-semibold tracking-[-.058em]">
                        Every referral.
                        <br />A clear next step.
                    </p>
                </div>
                <div className="absolute inset-x-0 bottom-0 h-[48%] valley bg-cover bg-no-repeat bg-[69%_bottom]" />
            </aside>
        </main>
    );
}
