'use client';

import { useEffect, useState, type ReactNode } from 'react';
import Link from '@/components/OrgLink';
import api from '@/lib/api';
import { TYPE_FACTURE_LABELS } from '@/lib/espace';
import { useAuthStore } from '@/store/authStore';

// ─── Données ─────────────────────────────────────────────────────────────────

interface Resume {
  compteurs: {
    biens: number;
    biens_disponibles: number;
    annonces_publiees: number;
    locations_actives: number;
    contrats_actifs: number;
    prospects: number;
    employes?: number;
    factures_impayees?: number;
    montant_impaye?: number;
  };
  visites: { id: number; date: string; prospect: string | null; bien: string | null; agent: string | null }[];
  taches: { id: number; titre: string; date_echeance: string | null; priorite: 'haute' | 'normale' | 'basse'; statut: string }[];
  baux: { id: number; designation: string | null; locataire: string; date_fin: string }[];
  factures_en_retard?: { id: number; reference: string | null; type: string; client: string | null; montant: number; date_echeance: string }[];
}

interface Suggestion {
  score: number;
  raison: string | null;
  prospect: { id: number; nom: string; ville: string | null };
  bien: { id: number; designation: string; type_bien: string; prix: number | null; ville: string | null };
}

// ─── Formatage ───────────────────────────────────────────────────────────────

const dt = (n: number) => `${n.toLocaleString('fr-FR', { maximumFractionDigits: 3 })} DT`;

const jourSeul = (d: Date) => new Date(d.getFullYear(), d.getMonth(), d.getDate()).getTime();

/** « aujourd'hui », « demain », sinon « lun. 8 déc. ». */
function jourRelatif(iso: string): string {
  const d = new Date(iso);
  const ecart = Math.round((jourSeul(d) - jourSeul(new Date())) / 86_400_000);
  if (ecart === 0) return "aujourd'hui";
  if (ecart === 1) return 'demain';
  return d.toLocaleDateString('fr-FR', { weekday: 'short', day: 'numeric', month: 'short' });
}

function joursRestants(iso: string): number {
  return Math.round((jourSeul(new Date(iso)) - jourSeul(new Date())) / 86_400_000);
}

const dateCourte = (iso: string) =>
  new Date(iso).toLocaleDateString('fr-FR', { day: 'numeric', month: 'short' });

// ─── Éléments ────────────────────────────────────────────────────────────────

function Bloc({ titre, lien, children }: { titre: string; lien?: { href: string; label: string }; children: ReactNode }) {
  return (
    <section className="bg-white border border-stone-200 rounded-lg">
      <header className="flex items-baseline justify-between px-4 pt-3.5 pb-2.5 border-b border-stone-100">
        <h2 className="text-[13px] font-semibold text-stone-800">{titre}</h2>
        {lien && (
          <Link href={lien.href} className="text-xs text-stone-500 hover:text-stone-900 hover:underline underline-offset-2">
            {lien.label}
          </Link>
        )}
      </header>
      {children}
    </section>
  );
}

function Vide({ children }: { children: ReactNode }) {
  return <p className="px-4 py-6 text-sm text-stone-400">{children}</p>;
}

function Lignes({ n = 3 }: { n?: number }) {
  return (
    <div className="px-4 py-3 space-y-3 animate-pulse">
      {[...Array(n)].map((_, i) => <div key={i} className="h-4 bg-stone-100 rounded w-full" />)}
    </div>
  );
}

const PRIORITE: Record<string, string> = {
  haute: 'bg-red-500',
  normale: 'bg-stone-400',
  basse: 'bg-stone-200',
};

// ─── Page ────────────────────────────────────────────────────────────────────

export default function DashboardPage() {
  const { organisation, role } = useAuthStore();
  const gerant = role !== 'employe';

  const [resume, setResume] = useState<Resume | null>(null);
  const [erreur, setErreur] = useState(false);
  const [suggestions, setSuggestions] = useState<Suggestion[] | null>(null);

  useEffect(() => {
    api.get<Resume>('/org/dashboard')
      .then(({ data }) => setResume(data))
      .catch(() => setErreur(true));
    api.get('/org/dashboard/suggestions')
      .then(({ data }) => setSuggestions((data.suggestions ?? []).slice(0, 6)))
      .catch(() => setSuggestions([]));
  }, []);

  const c = resume?.compteurs;
  const aujourdhui = new Date().toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });

  const chiffres: { label: string; valeur: ReactNode; detail?: ReactNode; href: string }[] = c ? [
    { label: 'Biens', valeur: c.biens, detail: `${c.biens_disponibles} disponible${c.biens_disponibles > 1 ? 's' : ''}`, href: '/dashboard/biens' },
    { label: 'Locations en cours', valeur: c.locations_actives, href: '/dashboard/locations' },
    { label: 'Contrats actifs', valeur: c.contrats_actifs, href: '/dashboard/contrats' },
    { label: 'Prospects', valeur: c.prospects, href: '/dashboard/prospects' },
    { label: 'Annonces en ligne', valeur: c.annonces_publiees, href: '/dashboard/annonces' },
    ...(gerant && c.factures_impayees !== undefined ? [{
      label: 'Reste à encaisser',
      valeur: <span className={c.factures_impayees ? 'text-amber-700' : undefined}>{dt(c.montant_impaye ?? 0)}</span>,
      detail: `${c.factures_impayees} facture${c.factures_impayees > 1 ? 's' : ''}`,
      href: '/dashboard/factures',
    }] : []),
  ] : [];

  const creer = [
    { href: '/dashboard/biens/nouveau', label: 'Bien' },
    { href: '/dashboard/prospects/nouveau', label: 'Prospect' },
    { href: '/dashboard/contrats/nouveau', label: 'Contrat' },
    ...(gerant ? [{ href: '/dashboard/factures/nouvelle', label: 'Facture' }] : []),
  ];

  return (
    <div className="px-5 py-6 lg:px-10 lg:py-8 max-w-[1240px]">

      {/* En-tête */}
      <div className="flex flex-wrap items-end justify-between gap-4 mb-7">
        <div>
          <p className="text-xs text-stone-500 first-letter:uppercase">{aujourdhui}</p>
          <h1 className="text-xl font-semibold text-stone-900 mt-0.5">{organisation?.nom ?? 'Accueil'}</h1>
        </div>
        <div className="flex items-center gap-1.5 text-sm">
          <span className="text-stone-400 mr-1 hidden sm:inline">Nouveau :</span>
          {creer.map(a => (
            <Link key={a.href} href={a.href}
              className="px-2.5 py-1 rounded-md border border-stone-300 bg-white text-stone-700 hover:border-stone-500 hover:text-stone-900">
              {a.label}
            </Link>
          ))}
        </div>
      </div>

      {erreur && (
        <p className="mb-6 text-sm text-red-700 border border-red-200 bg-red-50 rounded-md px-3 py-2">
          Le résumé n&apos;a pas pu être chargé. Rechargez la page.
        </p>
      )}

      {/* Chiffres */}
      <div className={`grid gap-px bg-stone-200 border border-stone-200 rounded-lg overflow-hidden mb-6
        grid-cols-2 [&>*:last-child:nth-child(odd)]:col-span-2 sm:[&>*:last-child:nth-child(odd)]:col-span-1
        ${chiffres.length === 5 ? 'sm:grid-cols-5' : 'sm:grid-cols-3 xl:grid-cols-6'}`}>
        {!c
          ? [...Array(6)].map((_, i) => (
              <div key={i} className="bg-white px-4 py-3.5 animate-pulse">
                <div className="h-3 w-16 bg-stone-100 rounded mb-2" />
                <div className="h-6 w-10 bg-stone-100 rounded" />
              </div>
            ))
          : chiffres.map(ch => (
              <Link key={ch.label} href={ch.href} className="bg-white px-4 py-3.5 hover:bg-stone-50">
                <p className="text-xs text-stone-500">{ch.label}</p>
                <p className="text-2xl font-semibold text-stone-900 tabular-nums mt-1 leading-none">{ch.valeur}</p>
                {ch.detail && <p className="text-xs text-stone-400 mt-1.5">{ch.detail}</p>}
              </Link>
            ))}
      </div>

      <div className="grid gap-6 lg:grid-cols-3 items-start">

        {/* Colonne principale */}
        <div className="lg:col-span-2 space-y-6">

          <Bloc titre={gerant ? 'Visites des 7 prochains jours' : 'Mes visites des 7 prochains jours'}
            lien={{ href: '/dashboard/visites', label: 'Toutes les visites' }}>
            {!resume ? <Lignes /> : resume.visites.length === 0 ? (
              <Vide>Aucune visite planifiée cette semaine.</Vide>
            ) : (
              <ul className="divide-y divide-stone-100">
                {resume.visites.map(v => (
                  <li key={v.id} className="flex gap-4 px-4 py-2.5 text-sm">
                    <div className="w-24 shrink-0">
                      <p className="text-stone-800 first-letter:uppercase">{jourRelatif(v.date)}</p>
                      <p className="text-xs text-stone-400 tabular-nums">
                        {new Date(v.date).toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' })}
                      </p>
                    </div>
                    <div className="min-w-0 flex-1">
                      <p className="text-stone-800 truncate">{v.prospect ?? 'Prospect non renseigné'}</p>
                      <p className="text-xs text-stone-500 truncate">{v.bien ?? '—'}</p>
                    </div>
                    {gerant && v.agent && <p className="text-xs text-stone-400 shrink-0 self-center hidden sm:block">{v.agent}</p>}
                  </li>
                ))}
              </ul>
            )}
          </Bloc>

          {gerant && (
            <Bloc titre="Factures échues" lien={{ href: '/dashboard/factures', label: 'Toutes les factures' }}>
              {!resume ? <Lignes /> : !resume.factures_en_retard?.length ? (
                <Vide>Aucune facture en retard de paiement.</Vide>
              ) : (
                <table className="w-full text-sm">
                  <tbody className="divide-y divide-stone-100">
                    {resume.factures_en_retard.map(f => {
                      const retard = -joursRestants(f.date_echeance);
                      return (
                        <tr key={f.id} className="hover:bg-stone-50">
                          <td className="px-4 py-2.5">
                            <Link href={`/dashboard/factures/${f.id}`} className="text-stone-800 hover:underline underline-offset-2">
                              {f.client ?? 'Client inconnu'}
                            </Link>
                            <p className="text-xs text-stone-400">
                              {TYPE_FACTURE_LABELS[f.type] ?? f.type}{f.reference ? ` · ${f.reference}` : ''}
                            </p>
                          </td>
                          <td className="px-4 py-2.5 text-xs text-red-700 whitespace-nowrap">
                            {retard > 0 ? `${retard} j de retard` : 'échue'}
                          </td>
                          <td className="px-4 py-2.5 text-right tabular-nums text-stone-800 whitespace-nowrap">{dt(f.montant)}</td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              )}
            </Bloc>
          )}

          <Bloc titre="Prospects et biens à rapprocher" lien={{ href: '/dashboard/prospects', label: 'Prospects' }}>
            {suggestions === null ? <Lignes n={4} /> : suggestions.length === 0 ? (
              <Vide>Pas de rapprochement proposé pour l&apos;instant.</Vide>
            ) : (
              <ul className="divide-y divide-stone-100">
                {suggestions.map((s, i) => (
                  <li key={i} className="px-4 py-2.5 text-sm">
                    <div className="flex items-baseline gap-3">
                      <span className="w-8 shrink-0 tabular-nums font-medium text-stone-700" title="Score de correspondance">{s.score}</span>
                      <p className="min-w-0 flex-1 truncate">
                        <Link href={`/dashboard/prospects/${s.prospect.id}`} className="text-stone-800 hover:underline underline-offset-2">{s.prospect.nom}</Link>
                        <span className="text-stone-400"> pour </span>
                        <Link href={`/dashboard/biens/${s.bien.id}`} className="text-stone-800 hover:underline underline-offset-2">{s.bien.designation}</Link>
                      </p>
                      {s.bien.prix != null && (
                        <span className="text-xs text-stone-500 tabular-nums shrink-0 hidden sm:inline">{dt(Number(s.bien.prix))}</span>
                      )}
                    </div>
                    {s.raison && <p className="pl-11 text-xs text-stone-500 line-clamp-1" title={s.raison}>{s.raison}</p>}
                  </li>
                ))}
              </ul>
            )}
          </Bloc>
        </div>

        {/* Colonne latérale */}
        <div className="space-y-6">
          <Bloc titre={gerant ? 'Tâches ouvertes' : 'Mes tâches'} lien={{ href: '/dashboard/taches', label: 'Gérer' }}>
            {!resume ? <Lignes /> : resume.taches.length === 0 ? (
              <Vide>Rien en attente.</Vide>
            ) : (
              <ul className="divide-y divide-stone-100">
                {resume.taches.map(t => {
                  const reste = t.date_echeance ? joursRestants(t.date_echeance) : null;
                  return (
                    <li key={t.id} className="flex items-start gap-2.5 px-4 py-2.5 text-sm">
                      <span className={`mt-1.5 w-1.5 h-1.5 rounded-full shrink-0 ${PRIORITE[t.priorite]}`} title={`Priorité ${t.priorite}`} />
                      <div className="min-w-0 flex-1">
                        <p className="text-stone-800">{t.titre}</p>
                        {t.date_echeance && (
                          <p className={`text-xs ${reste !== null && reste < 0 ? 'text-red-700' : 'text-stone-400'}`}>
                            {reste !== null && reste < 0 ? 'en retard, ' : 'pour le '}{dateCourte(t.date_echeance)}
                          </p>
                        )}
                      </div>
                      {t.statut === 'en_cours' && <span className="text-[11px] text-stone-500 shrink-0">en cours</span>}
                    </li>
                  );
                })}
              </ul>
            )}
          </Bloc>

          <Bloc titre="Fins de bail (60 jours)" lien={{ href: '/dashboard/locations', label: 'Locations' }}>
            {!resume ? <Lignes /> : resume.baux.length === 0 ? (
              <Vide>Aucun bail ne se termine dans les deux mois.</Vide>
            ) : (
              <ul className="divide-y divide-stone-100">
                {resume.baux.map(b => {
                  const reste = joursRestants(b.date_fin);
                  return (
                    <li key={b.id} className="px-4 py-2.5 text-sm">
                      <div className="flex items-baseline justify-between gap-3">
                        <Link href={`/dashboard/locations/${b.id}`} className="text-stone-800 truncate hover:underline underline-offset-2">
                          {b.locataire}
                        </Link>
                        <span className={`text-xs tabular-nums shrink-0 ${reste <= 15 ? 'text-amber-700' : 'text-stone-500'}`}>
                          {dateCourte(b.date_fin)}
                        </span>
                      </div>
                      {b.designation && <p className="text-xs text-stone-400 truncate">{b.designation}</p>}
                    </li>
                  );
                })}
              </ul>
            )}
          </Bloc>
        </div>
      </div>
    </div>
  );
}
