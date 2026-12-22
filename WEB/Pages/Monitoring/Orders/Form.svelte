<script>
    import { page, router, useForm } from "@inertiajs/svelte";
    import SidebarLayout from "../../../Components/SidebarLayout.svelte";
    import Card from "../../../Components/Card.svelte";
    import Button from "../../../Components/Button.svelte";
    import Input from "../../../Components/Input.svelte";
    import FormField from "../../../Components/FormField.svelte";

    let {
        mode = "create",
        order = null,
        options = { branches: [], requiredMap: { orders: {}, jaminan: {}, penjamin: {} } },
    } = $props();

    let authUser = $derived(page.props.authUser ?? "");
    let flash = $derived(page.props.flash ?? {});
    let reqMap = $derived(options.requiredMap ?? { orders: {}, jaminan: {}, penjamin: {} });

    function emptyJaminan() {
        return {
            id: null,
            jenis_jaminan: "kendaraan",
            merk: "",
            tipe: "",
            tahun: "",
            warna: "",
            atas_nama: "",
            no_polisi: "",
            no_rangka: "",
            no_mesin: "",
            no_bpkb: "",
            nilai: "",
        };
    }

    function emptyPenjamin() {
        return {
            id: null,
            nama: "",
            jenis_kelamin: "L",
            no_identitas: "",
            no_hp: "",
            alamat: "",
            pekerjaan: "",
            hub_cust: "",
            pendapatan: "",
        };
    }

    const form = useForm({
        order_number: order?.order_number ?? "",
        order_date: order?.order_date ?? new Date().toISOString().slice(0, 10),
        branch_id: order?.branch_id ?? (options.branches?.[0]?.id ?? ""),
        customer_name: order?.customer_name ?? "",
        customer_nik: order?.customer_nik ?? "",
        customer_phone: order?.customer_phone ?? "",
        customer_address: order?.customer_address ?? "",
        installment_type: order?.installment_type ?? "bulanan",
        submission_value: order?.submission_value ?? "",
        tenor: order?.tenor ?? "",
        installment: order?.installment ?? "",
        survey_note: order?.survey_note ?? "",
        jaminan: order?.jaminan?.length ? order.jaminan : [emptyJaminan()],
        penjamin: order?.penjamin?.length ? order.penjamin : [],
    });

    function addJaminan() {
        form.jaminan = [...form.jaminan, emptyJaminan()];
    }

    function removeJaminan(index) {
        if (!confirm("Hapus data jaminan ini?")) return;
        form.jaminan = form.jaminan.filter((_, idx) => idx !== index);
    }

    function addPenjamin() {
        form.penjamin = [...form.penjamin, emptyPenjamin()];
    }

    function removePenjamin(index) {
        if (!confirm("Hapus data penjamin ini?")) return;
        form.penjamin = form.penjamin.filter((_, idx) => idx !== index);
    }

    function isReq(category, key) {
        return Boolean(reqMap?.[category]?.[key]);
    }

    function submit(e) {
        e.preventDefault();
        if (mode === "edit" && order?.id) {
            form.put(`/monitoring/orders/${order.id}`, { preserveScroll: true });
        } else {
            form.post("/monitoring/orders", { preserveScroll: true });
        }
    }
</script>

<svelte:head>
    <title>{mode === "edit" ? "Edit Order" : "Tambah Order"} - KSP Djaya</title>
</svelte:head>

<SidebarLayout {authUser}>
    <div class="mx-auto max-w-5xl space-y-6 p-1 sm:p-3">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <Button variant="outline" size="sm" onclick={() => router.visit("/monitoring/orders")}>
                    ← Kembali
                </Button>
                <div>
                    <h1 class="text-lg font-bold text-zinc-900 tracking-tight">
                        {mode === "edit" ? `Edit Order ${order?.order_number ?? ""}` : "Tambah Order Baru"}
                    </h1>
                    <p class="text-xs text-zinc-500">
                        Field bertanda <span class="text-rose-600 font-semibold">*</span> wajib diisi sesuai pengaturan Form Settings.
                    </p>
                </div>
            </div>
        </div>

        {#if flash?.error}
            <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                {flash.error}
            </div>
        {/if}

        <form onsubmit={submit} class="space-y-6">
            <!-- Section 1: Data Order -->
            <Card class="p-5 sm:p-6 space-y-4">
                <h2 class="text-sm font-bold text-zinc-900 border-b border-zinc-100 pb-2">
                    1. Data Order & Debitur
                </h2>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <FormField label="Nomor Order" forId="order_number" required={isReq("orders", "order_number")} error={form.errors.order_number}>
                        <Input id="order_number" bind:value={form.order_number} required={isReq("orders", "order_number")} placeholder="ORD/202612/0001" />
                    </FormField>

                    <FormField label="Tanggal Order" forId="order_date" required={isReq("orders", "order_date")} error={form.errors.order_date}>
                        <Input id="order_date" type="date" bind:value={form.order_date} required={isReq("orders", "order_date")} />
                    </FormField>

                    <FormField label="Cabang" forId="branch_id" required={isReq("orders", "branch_id")} error={form.errors.branch_id}>
                        <select
                            id="branch_id"
                            bind:value={form.branch_id}
                            required={isReq("orders", "branch_id")}
                            class="flex h-9 w-full rounded-md border border-zinc-200 bg-white px-3 text-sm text-zinc-900 focus:border-emerald-600 focus:outline-none"
                        >
                            <option value="">-- Pilih Cabang --</option>
                            {#each options.branches as b (b.id)}
                                <option value={b.id}>{b.name} ({b.code})</option>
                            {/each}
                        </select>
                    </FormField>

                    <FormField label="Nama Debitur" forId="customer_name" required={isReq("orders", "customer_name")} error={form.errors.customer_name}>
                        <Input id="customer_name" bind:value={form.customer_name} required={isReq("orders", "customer_name")} placeholder="Nama lengkap debitur" />
                    </FormField>

                    <FormField label="NIK Debitur" forId="customer_nik" required={isReq("orders", "customer_nik")} error={form.errors.customer_nik}>
                        <Input id="customer_nik" bind:value={form.customer_nik} required={isReq("orders", "customer_nik")} placeholder="16 digit NIK" />
                    </FormField>

                    <FormField label="No. HP Debitur" forId="customer_phone" required={isReq("orders", "customer_phone")} error={form.errors.customer_phone}>
                        <Input id="customer_phone" bind:value={form.customer_phone} required={isReq("orders", "customer_phone")} placeholder="08..." />
                    </FormField>

                    <FormField label="Tipe Angsuran" forId="installment_type" required={isReq("orders", "installment_type")} error={form.errors.installment_type}>
                        <select
                            id="installment_type"
                            bind:value={form.installment_type}
                            required={isReq("orders", "installment_type")}
                            class="flex h-9 w-full rounded-md border border-zinc-200 bg-white px-3 text-sm text-zinc-900 focus:border-emerald-600 focus:outline-none"
                        >
                            <option value="bulanan">Bulanan</option>
                            <option value="musiman">Musiman</option>
                            <option value="bunga_menurun">Bunga Menurun</option>
                        </select>
                    </FormField>

                    <FormField label="Nominal Pengajuan" forId="submission_value" required={isReq("orders", "submission_value")} error={form.errors.submission_value}>
                        <Input id="submission_value" type="number" bind:value={form.submission_value} required={isReq("orders", "submission_value")} placeholder="1000000" />
                    </FormField>

                    <FormField label="Tenor (Bulan)" forId="tenor" required={isReq("orders", "tenor")} error={form.errors.tenor}>
                        <Input id="tenor" type="number" bind:value={form.tenor} required={isReq("orders", "tenor")} placeholder="12" />
                    </FormField>

                    <FormField label="Angsuran" forId="installment" required={isReq("orders", "installment")} error={form.errors.installment}>
                        <Input id="installment" type="number" bind:value={form.installment} required={isReq("orders", "installment")} placeholder="0" />
                    </FormField>

                    <FormField label="Alamat Debitur" forId="customer_address" required={isReq("orders", "customer_address")} error={form.errors.customer_address} class="sm:col-span-2">
                        <Input id="customer_address" bind:value={form.customer_address} required={isReq("orders", "customer_address")} placeholder="Alamat lengkap" />
                    </FormField>

                    <FormField label="Catatan Order" forId="survey_note" required={isReq("orders", "survey_note")} error={form.errors.survey_note} class="sm:col-span-2 lg:col-span-3">
                        <Input id="survey_note" bind:value={form.survey_note} required={isReq("orders", "survey_note")} placeholder="Catatan tambahan..." />
                    </FormField>
                </div>
            </Card>

            <!-- Section 2: Multi Jaminan -->
            <Card class="p-5 sm:p-6 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-zinc-100 pb-2">
                    <div>
                        <h2 class="text-sm font-bold text-zinc-900">2. Data Jaminan ({form.jaminan.length})</h2>
                        <p class="text-xs text-zinc-500">Dapat menambahkan lebih dari satu jaminan dalam satu order.</p>
                    </div>
                    <Button type="button" variant="outline" size="sm" onclick={addJaminan}>
                        + Tambah Jaminan
                    </Button>
                </div>

                {#if form.jaminan.length === 0}
                    <div class="rounded-lg border border-dashed border-zinc-200 p-6 text-center text-xs text-zinc-500">
                        Belum ada jaminan. Klik <strong>+ Tambah Jaminan</strong> untuk menambahkan.
                    </div>
                {:else}
                    <div class="space-y-4">
                        {#each form.jaminan as j, idx (idx)}
                            <div class="rounded-xl border border-zinc-200 bg-zinc-50/50 p-4 space-y-3">
                                <div class="flex items-center justify-between border-b border-zinc-200/70 pb-2">
                                    <span class="text-xs font-semibold text-zinc-800">Jaminan #{idx + 1}</span>
                                    <Button type="button" variant="destructive" size="sm" onclick={() => removeJaminan(idx)}>
                                        Hapus
                                    </Button>
                                </div>

                                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                    <FormField label="Jenis Jaminan" required={isReq("jaminan", "jenis_jaminan")} error={form.errors[`jaminan.${idx}.jenis_jaminan`]}>
                                        <select
                                            bind:value={j.jenis_jaminan}
                                            required={isReq("jaminan", "jenis_jaminan")}
                                            class="flex h-9 w-full rounded-md border border-zinc-200 bg-white px-3 text-sm text-zinc-900 focus:border-emerald-600 focus:outline-none"
                                        >
                                            <option value="kendaraan">Kendaraan</option>
                                            <option value="sertifikat">Sertifikat</option>
                                        </select>
                                    </FormField>

                                    <FormField label={j.jenis_jaminan === "sertifikat" ? "Status Kepemilikan" : "Merk"} required={isReq("jaminan", "merk")} error={form.errors[`jaminan.${idx}.merk`]}>
                                        <Input bind:value={j.merk} required={isReq("jaminan", "merk")} />
                                    </FormField>

                                    <FormField label={j.jenis_jaminan === "sertifikat" ? "Luas Tanah" : "Tipe"} required={isReq("jaminan", "tipe")} error={form.errors[`jaminan.${idx}.tipe`]}>
                                        <Input bind:value={j.tipe} required={isReq("jaminan", "tipe")} />
                                    </FormField>

                                    <FormField label="Atas Nama" required={isReq("jaminan", "atas_nama")} error={form.errors[`jaminan.${idx}.atas_nama`]}>
                                        <Input bind:value={j.atas_nama} required={isReq("jaminan", "atas_nama")} />
                                    </FormField>

                                    <FormField label={j.jenis_jaminan === "sertifikat" ? "No. Sertifikat" : "No. BPKB"} required={isReq("jaminan", "no_bpkb")} error={form.errors[`jaminan.${idx}.no_bpkb`]}>
                                        <Input bind:value={j.no_bpkb} required={isReq("jaminan", "no_bpkb")} />
                                    </FormField>

                                    <FormField label={j.jenis_jaminan === "sertifikat" ? "Lokasi" : "No. Polisi"} required={isReq("jaminan", "no_polisi")} error={form.errors[`jaminan.${idx}.no_polisi`]}>
                                        <Input bind:value={j.no_polisi} required={isReq("jaminan", "no_polisi")} />
                                    </FormField>

                                    {#if j.jenis_jaminan === "kendaraan"}
                                        <FormField label="Tahun" required={isReq("jaminan", "tahun")} error={form.errors[`jaminan.${idx}.tahun`]}>
                                            <Input bind:value={j.tahun} required={isReq("jaminan", "tahun")} />
                                        </FormField>
                                        <FormField label="Warna" required={isReq("jaminan", "warna")} error={form.errors[`jaminan.${idx}.warna`]}>
                                            <Input bind:value={j.warna} required={isReq("jaminan", "warna")} />
                                        </FormField>
                                        <FormField label="No. Rangka" required={isReq("jaminan", "no_rangka")} error={form.errors[`jaminan.${idx}.no_rangka`]}>
                                            <Input bind:value={j.no_rangka} required={isReq("jaminan", "no_rangka")} />
                                        </FormField>
                                        <FormField label="No. Mesin" required={isReq("jaminan", "no_mesin")} error={form.errors[`jaminan.${idx}.no_mesin`]}>
                                            <Input bind:value={j.no_mesin} required={isReq("jaminan", "no_mesin")} />
                                        </FormField>
                                    {/if}

                                    <FormField label="Nilai Jaminan" required={isReq("jaminan", "nilai")} error={form.errors[`jaminan.${idx}.nilai`]}>
                                        <Input type="number" bind:value={j.nilai} required={isReq("jaminan", "nilai")} />
                                    </FormField>
                                </div>
                            </div>
                        {/each}
                    </div>
                {/if}
            </Card>

            <!-- Section 3: Multi Penjamin -->
            <Card class="p-5 sm:p-6 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-zinc-100 pb-2">
                    <div>
                        <h2 class="text-sm font-bold text-zinc-900">3. Data Penjamin ({form.penjamin.length})</h2>
                        <p class="text-xs text-zinc-500">Dapat menambahkan lebih dari satu penjamin dalam satu order.</p>
                    </div>
                    <Button type="button" variant="outline" size="sm" onclick={addPenjamin}>
                        + Tambah Penjamin
                    </Button>
                </div>

                {#if form.penjamin.length === 0}
                    <div class="rounded-lg border border-dashed border-zinc-200 p-6 text-center text-xs text-zinc-500">
                        Belum ada penjamin. Klik <strong>+ Tambah Penjamin</strong> untuk menambahkan.
                    </div>
                {:else}
                    <div class="space-y-4">
                        {#each form.penjamin as p, idx (idx)}
                            <div class="rounded-xl border border-zinc-200 bg-zinc-50/50 p-4 space-y-3">
                                <div class="flex items-center justify-between border-b border-zinc-200/70 pb-2">
                                    <span class="text-xs font-semibold text-zinc-800">Penjamin #{idx + 1}</span>
                                    <Button type="button" variant="destructive" size="sm" onclick={() => removePenjamin(idx)}>
                                        Hapus
                                    </Button>
                                </div>

                                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                    <FormField label="Nama Penjamin" required={isReq("penjamin", "nama")} error={form.errors[`penjamin.${idx}.nama`]}>
                                        <Input bind:value={p.nama} required={isReq("penjamin", "nama")} />
                                    </FormField>

                                    <FormField label="Jenis Kelamin" required={isReq("penjamin", "jenis_kelamin")} error={form.errors[`penjamin.${idx}.jenis_kelamin`]}>
                                        <select
                                            bind:value={p.jenis_kelamin}
                                            required={isReq("penjamin", "jenis_kelamin")}
                                            class="flex h-9 w-full rounded-md border border-zinc-200 bg-white px-3 text-sm text-zinc-900 focus:border-emerald-600 focus:outline-none"
                                        >
                                            <option value="L">Laki-laki</option>
                                            <option value="P">Perempuan</option>
                                        </select>
                                    </FormField>

                                    <FormField label="No. Identitas (KTP)" required={isReq("penjamin", "no_identitas")} error={form.errors[`penjamin.${idx}.no_identitas`]}>
                                        <Input bind:value={p.no_identitas} required={isReq("penjamin", "no_identitas")} />
                                    </FormField>

                                    <FormField label="Nomor HP Penjamin" required={isReq("penjamin", "no_hp")} error={form.errors[`penjamin.${idx}.no_hp`]}>
                                        <Input bind:value={p.no_hp} required={isReq("penjamin", "no_hp")} />
                                    </FormField>

                                    <FormField label="Pekerjaan" required={isReq("penjamin", "pekerjaan")} error={form.errors[`penjamin.${idx}.pekerjaan`]}>
                                        <Input bind:value={p.pekerjaan} required={isReq("penjamin", "pekerjaan")} />
                                    </FormField>

                                    <FormField label="Hubungan dengan Debitur" required={isReq("penjamin", "hub_cust")} error={form.errors[`penjamin.${idx}.hub_cust`]}>
                                        <Input bind:value={p.hub_cust} required={isReq("penjamin", "hub_cust")} />
                                    </FormField>

                                    <FormField label="Pendapatan" required={isReq("penjamin", "pendapatan")} error={form.errors[`penjamin.${idx}.pendapatan`]}>
                                        <Input bind:value={p.pendapatan} required={isReq("penjamin", "pendapatan")} />
                                    </FormField>

                                    <FormField label="Alamat Penjamin" required={isReq("penjamin", "alamat")} error={form.errors[`penjamin.${idx}.alamat`]}>
                                        <Input bind:value={p.alamat} required={isReq("penjamin", "alamat")} />
                                    </FormField>
                                </div>
                            </div>
                        {/each}
                    </div>
                {/if}
            </Card>

            <div class="flex items-center justify-end gap-2">
                <Button variant="outline" onclick={() => router.visit("/monitoring/orders")}>
                    Batal
                </Button>
                <Button type="submit" disabled={form.processing}>
                    {form.processing ? "Menyimpan..." : mode === "edit" ? "Simpan Perubahan" : "Simpan Order"}
                </Button>
            </div>
        </form>
    </div>
</SidebarLayout>
